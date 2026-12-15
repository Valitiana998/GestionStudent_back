<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_routes_require_a_bearer_token(): void
    {
        $this->getJson('/api/v1/students')
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_login_returns_a_bearer_token_that_can_list_students(): void
    {
        $user = User::factory()->create(['password' => 'password']);
        Student::factory()->count(2)->create();

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk()->assertJsonPath('success', true);

        $token = $login->json('data.token');

        $this->withToken($token)->getJson('/api/v1/students?per_page=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonCount(1, 'data');
    }

    public function test_student_can_be_created_updated_viewed_and_deleted(): void
    {
        $user = User::factory()->create();
        $token = 'test-token';
        ApiToken::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
        ]);

        $created = $this->withToken($token)->postJson('/api/v1/students', [
            'name' => 'Aina Rakoto',
            'email' => 'aina@example.test',
            'phone' => '+261340000000',
            'enrolled_at' => '2026-12-15',
        ])->assertCreated()->assertJsonPath('data.name', 'Aina Rakoto');

        $id = $created->json('data.id');

        $this->getJson("/api/v1/students/{$id}")
            ->assertOk()
            ->assertJsonPath('data.email', 'aina@example.test')
            ->assertJsonPath('data.enrollments', []);

        $this->putJson("/api/v1/students/{$id}", ['name' => 'Aina R.'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Aina R.');

        $this->deleteJson("/api/v1/students/{$id}")->assertNoContent();
        $this->getJson("/api/v1/students/{$id}")->assertNotFound();
    }

    public function test_student_validation_returns_422_with_error_details(): void
    {
        $user = User::factory()->create();
        ApiToken::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', 'test-token'),
        ]);

        $this->withToken('test-token')->postJson('/api/v1/students', ['email' => 'invalid'])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['errors' => ['name', 'email']]);
    }
}