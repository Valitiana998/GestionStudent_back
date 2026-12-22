<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Instructor;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SchoolApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_course_and_instructor_catalogs_are_public_and_paginated(): void
    {
        $instructor = Instructor::create([
            'name' => 'Noro Rakoto',
            'email' => 'noro@example.test',
            'specialty' => 'Cybersécurité',
        ]);
        Course::create([
            'title' => 'Sécurité web',
            'description' => null,
            'price' => 7000,
            'duration_hours' => 20,
            'instructor_id' => $instructor->id,
        ]);

        $this->getJson('/api/v1/courses?sort=price&direction=asc&per_page=1')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('data.0.title', 'Sécurité web');

        $this->getJson('/api/v1/instructors?name=Noro&per_page=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.email', 'noro@example.test');
    }

    public function test_dashboard_endpoint_returns_all_initial_data_in_one_response(): void
    {
        [$student, $course] = $this->makeStudentAndCourse();
        Enrollment::create(['student_id' => $student->id, 'course_id' => $course->id]);
        $token = User::factory()->create()->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonCount(1, 'data.students')
            ->assertJsonCount(1, 'data.courses')
            ->assertJsonCount(1, 'data.instructors')
            ->assertJsonCount(1, 'data.enrollments')
            ->assertJsonPath('data.enrollments.0.payment_status', 'unpaid');
    }

    public function test_enrollment_creation_rejects_duplicates_and_can_be_completed(): void
    {
        [$student, $course] = $this->makeStudentAndCourse();
        $token = User::factory()->create()->createToken('test')->plainTextToken;
        $this->withToken($token);
        $payload = ['student_id' => $student->id, 'course_id' => $course->id, 'payment_status' => 'paid'];

        $created = $this->postJson('/api/v1/enrollments', $payload)
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.payment_status', 'unpaid');
        $id = $created->json('data.id');

        $this->postJson('/api/v1/enrollments', $payload)
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $this->patchJson("/api/v1/enrollments/{$id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
    }

    public function test_checkout_creates_a_stripe_session_using_the_course_price(): void
    {
        [$student, $course] = $this->makeStudentAndCourse();
        $enrollment = Enrollment::create(['student_id' => $student->id, 'course_id' => $course->id]);
        $token = User::factory()->create()->createToken('test')->plainTextToken;
        config([
            'services.stripe.secret' => 'sk_test_example',
            'services.stripe.currency' => 'usd',
            'services.stripe.mga_per_currency_unit' => 5000,
            'services.stripe.frontend_url' => 'http://localhost:5173',
        ]);
        Http::fake(['https://api.stripe.com/v1/checkout/sessions' => Http::response([
            'id' => 'cs_test_123',
            'url' => 'https://checkout.stripe.com/c/pay/cs_test_123',
        ], 200)]);

        $this->withToken($token)
            ->postJson("/api/v1/enrollments/{$enrollment->id}/checkout")
            ->assertCreated()
            ->assertJsonPath('data.checkout_url', 'https://checkout.stripe.com/c/pay/cs_test_123')
            ->assertJsonPath('data.currency', 'usd')
            ->assertJsonPath('data.amount', 100);

        Http::assertSent(fn ($request) => $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
            && $request['payment_intent_data']['metadata']['enrollment_id'] === (string) $enrollment->id);
    }

    public function test_payment_intent_webhook_updates_enrollment_when_checkout_metadata_is_present(): void
    {
        [$student, $course] = $this->makeStudentAndCourse();
        $enrollment = Enrollment::create(['student_id' => $student->id, 'course_id' => $course->id]);
        config(['services.stripe.webhook_secret' => 'test-webhook-secret']);
        $rawBody = json_encode([
            'type' => 'payment_intent.succeeded',
            'data' => ['object' => [
                'status' => 'succeeded',
                'amount_received' => 100,
                'currency' => 'usd',
                'metadata' => ['enrollment_id' => (string) $enrollment->id, 'expected_amount' => '100', 'currency' => 'usd'],
            ]],
        ], JSON_UNESCAPED_SLASHES);
        $timestamp = (string) time();
        $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$rawBody, 'test-webhook-secret');

        $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $signature,
        ], $rawBody)->assertOk()->assertJsonPath('received', true);

        $this->assertDatabaseHas('enrollments', ['id' => $enrollment->id, 'status' => 'active', 'payment_status' => 'paid']);
    }

    public function test_stripe_webhook_verifies_signature_and_updates_enrollment(): void
    {
        [$student, $course] = $this->makeStudentAndCourse();
        $enrollment = Enrollment::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);
        config(['services.stripe.webhook_secret' => 'test-webhook-secret']);
        $rawBody = json_encode([
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'payment_status' => 'paid',
                'amount_total' => 100,
                'currency' => 'usd',
                'client_reference_id' => (string) $enrollment->id,
                'metadata' => ['enrollment_id' => (string) $enrollment->id, 'expected_amount' => '100', 'currency' => 'usd'],
            ]],
        ], JSON_UNESCAPED_SLASHES);
        $timestamp = (string) time();
        $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$rawBody, 'test-webhook-secret');

        $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $signature,
        ], $rawBody)->assertOk()->assertJsonPath('received', true);

        $this->assertDatabaseHas('enrollments', [
            'id' => $enrollment->id,
            'status' => 'active',
            'payment_status' => 'paid',
        ]);

        $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], $rawBody)->assertUnauthorized()->assertJsonPath('message', 'Signature Stripe invalide.');
    }

    public function test_exam_payment_webhook_verifies_raw_body_hmac_and_updates_enrollment(): void
    {
        [$student, $course] = $this->makeStudentAndCourse();
        $enrollment = Enrollment::create(['student_id' => $student->id, 'course_id' => $course->id]);
        config(['services.webhook.secret' => 'secret_examen_2027']);
        $rawBody = json_encode([
            'event' => 'payment.succeeded',
            'data' => ['enrollment_id' => $enrollment->id, 'amount' => 5000, 'currency' => 'eur'],
        ], JSON_UNESCAPED_SLASHES);
        $signature = 'sha256='.hash_hmac('sha256', $rawBody, 'secret_examen_2027');

        $this->call('POST', '/api/v1/webhooks/payment', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $signature,
        ], $rawBody)->assertOk()->assertJsonPath('success', true)->assertJsonPath('received', true);

        $this->assertDatabaseHas('enrollments', [
            'id' => $enrollment->id,
            'payment_status' => 'paid',
            'status' => 'active',
        ]);

        $this->call('POST', '/api/v1/webhooks/payment', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], $rawBody)->assertUnauthorized()->assertJsonPath('message', 'Signature invalide');
    }

    public function test_course_delete_is_blocked_while_active_enrollments_exist(): void
    {
        [$student, $course] = $this->makeStudentAndCourse();
        Enrollment::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'status' => 'active',
            'payment_status' => 'paid',
        ]);
        $token = User::factory()->create()->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->deleteJson("/api/v1/courses/{$course->id}")
            ->assertStatus(409)
            ->assertJsonPath('success', false);
    }

    public function test_ai_description_is_saved_and_cached(): void
    {
        [$student, $course] = $this->makeStudentAndCourse();
        $token = User::factory()->create()->createToken('test')->plainTextToken;
        config([
            'services.openai.api_key' => 'test-key',
            'services.openai.base_url' => 'https://ai.example.test/v1',
            'services.openai.model' => 'test-model',
        ]);
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'Une formation pratique et complète.']]]])]);

        $path = "/api/v1/courses/{$course->id}/generate-description";
        $this->withToken($token)->postJson($path)
            ->assertOk()
            ->assertJsonPath('data.description', 'Une formation pratique et complète.');
        $this->postJson($path)
            ->assertOk()
            ->assertJsonPath('data.description', 'Une formation pratique et complète.');

        Http::assertSentCount(1);
        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'description' => 'Une formation pratique et complète.',
        ]);
    }

    public function test_ai_provider_400_returns_its_diagnostic_without_exposing_the_api_key(): void
    {
        [, $course] = $this->makeStudentAndCourse();
        $token = User::factory()->create()->createToken('test')->plainTextToken;
        config([
            'services.openai.api_key' => 'test-secret-key',
            'services.openai.base_url' => 'https://openrouter.example/api/v1',
            'services.openai.model' => 'missing/model:free',
        ]);
        Http::fake(['*' => Http::response([
            'error' => ['message' => 'No endpoints found for model missing/model:free'],
        ], 400)]);

        $this->withToken($token)
            ->postJson("/api/v1/courses/{$course->id}/generate-description")
            ->assertStatus(503)
            ->assertJsonPath('message', 'Le fournisseur IA a refusé la génération (HTTP 400). Détail : No endpoints found for model missing/model:free');

        Http::assertSent(fn ($request) => $request->url() === 'https://openrouter.example/api/v1/chat/completions');
        $this->assertDatabaseHas('courses', ['id' => $course->id, 'description' => null]);
    }

    /** @return array{Student, Course} */
    private function makeStudentAndCourse(): array
    {
        $instructor = Instructor::create([
            'name' => 'Lalana Rabe',
            'email' => fake()->unique()->safeEmail(),
            'specialty' => 'Développement web',
        ]);
        $student = Student::create([
            'name' => 'Aina Rakoto',
            'email' => fake()->unique()->safeEmail(),
        ]);
        $course = Course::create([
            'title' => 'Laravel pratique',
            'description' => null,
            'price' => 5000,
            'duration_hours' => 24,
            'instructor_id' => $instructor->id,
        ]);

        return [$student, $course];
    }
}