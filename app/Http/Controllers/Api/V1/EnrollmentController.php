<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

class EnrollmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'in:pending,active,completed'],
            'payment_status' => ['sometimes', 'in:unpaid,paid'],
        ]);
        if ($validator->fails()) return $this->validationError($validator);

        $perPage = (int) $request->query('per_page', 15);
        $enrollments = Enrollment::query()
            ->with(['student:id,name,email', 'course:id,title'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('payment_status'), fn ($q) => $q->where('payment_status', $request->query('payment_status')))
            ->orderBy('id')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $enrollments->items(),
            'meta' => ['total' => $enrollments->total(), 'current_page' => $enrollments->currentPage(), 'last_page' => $enrollments->lastPage(), 'per_page' => $enrollments->perPage()],
            'message' => 'Liste des inscriptions récupérée.',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'status' => ['sometimes', 'in:pending,active,completed'],
        ]);
        if ($validator->fails()) return $this->validationError($validator);

        $data = $validator->validated();
        if (Enrollment::where('student_id', $data['student_id'])->where('course_id', $data['course_id'])->exists()) {
            return response()->json(['success' => false, 'data' => null, 'message' => 'Cet étudiant est déjà inscrit à ce cours.'], 409);
        }

        $data['status'] = $data['status'] ?? 'pending';
        $data['payment_status'] = $data['payment_status'] ?? 'unpaid';
        $enrollment = Enrollment::create($data)->load(['student:id,name,email', 'course:id,title']);
        return response()->json(['success' => true, 'data' => $enrollment, 'message' => 'Inscription créée avec succès.'], 201);
    }

    public function complete(string $id): JsonResponse
    {
        $enrollment = Enrollment::with(['student:id,name,email', 'course:id,title'])->find($id);
        if (! $enrollment) return $this->notFound();
        $enrollment->update(['status' => 'completed']);
        return response()->json(['success' => true, 'data' => $enrollment->refresh(), 'message' => 'Inscription marquée comme terminée.']);
    }

    public function checkout(string $id): JsonResponse
    {
        $enrollment = Enrollment::with(['student:id,name,email', 'course:id,title,price'])->find($id);
        if (! $enrollment) return $this->notFound();
        if ($enrollment->payment_status === 'paid') {
            return response()->json(['success' => false, 'data' => null, 'message' => 'Cette inscription est déjà payée.'], 409);
        }

        $secret = (string) config('services.stripe.secret');
        $currency = (string) config('services.stripe.currency');
        $mgaPerCurrencyUnit = config('services.stripe.mga_per_currency_unit');
        if ($secret === '' || $currency === '' || ! is_numeric($mgaPerCurrencyUnit) || (float) $mgaPerCurrencyUnit <= 0) {
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => 'Stripe n’est pas configuré. Vérifiez les variables STRIPE_* et le taux de conversion MGA.',
            ], 503);
        }

        if ($currency === 'mga' || ! preg_match('/^[a-z]{3}$/', $currency)) {
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => 'La devise Stripe doit être un code de devise valide autre que MGA. Les prix en Ariary doivent être convertis.',
            ], 422);
        }

        $zeroDecimalCurrencies = ['bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf'];
        $minorUnits = in_array($currency, $zeroDecimalCurrencies, true) ? 1 : 100;
        $amount = (int) round(((float) $enrollment->course->price / (float) $mgaPerCurrencyUnit) * $minorUnits);
        if ($amount < 1) {
            return response()->json(['success' => false, 'data' => null, 'message' => 'Le prix converti est trop faible pour Stripe.'], 422);
        }

        $frontendUrl = rtrim((string) config('services.stripe.frontend_url'), '/');
        $metadata = [
            'enrollment_id' => (string) $enrollment->id,
            'expected_amount' => (string) $amount,
            'currency' => $currency,
        ];

        try {
            $stripeResponse = Http::withToken($secret)->asForm()->timeout(20)->post('https://api.stripe.com/v1/checkout/sessions', [
            'mode' => 'payment',
            'success_url' => $frontendUrl.'/?payment=success&enrollment_id='.$enrollment->id,
            'cancel_url' => $frontendUrl.'/?payment=cancelled&enrollment_id='.$enrollment->id,
            'client_reference_id' => (string) $enrollment->id,
            'customer_email' => $enrollment->student->email,
            'line_items' => [[
                'price_data' => [
                    'currency' => $currency,
                    'unit_amount' => $amount,
                    'product_data' => ['name' => $enrollment->course->title],
                ],
                'quantity' => 1,
            ]],
            'metadata' => $metadata,
            'payment_intent_data' => ['metadata' => $metadata],
            ]);
        } catch (\Illuminate\Http\Client\ConnectionException $exception) {
            report($exception);
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => 'Connexion à Stripe impossible. Vérifiez la connexion Internet du serveur puis réessayez.',
            ], 503);
        }

        if (! $stripeResponse->successful() || ! $stripeResponse->json('url')) {
            $stripeError = $stripeResponse->json('error.message');
            if (is_string($stripeError)) {
                $stripeError = trim(mb_substr(str_replace($secret, '[masquée]', strip_tags($stripeError)), 0, 300));
            }
            report(new \RuntimeException('Stripe Checkout session creation failed: HTTP '.$stripeResponse->status().($stripeError ? ' — '.$stripeError : '')));
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => 'Stripe refuse la création du paiement (HTTP '.$stripeResponse->status().'). '.($stripeError ?: 'Vérifiez la clé secrète, la devise et le montant de conversion.'),
            ], 502);
        }

        return response()->json([
            'success' => true,
            'data' => ['checkout_url' => $stripeResponse->json('url'), 'currency' => $currency, 'amount' => $amount],
            'message' => 'Session de paiement créée.',
        ], 201);
    }

    public function stripeWebhook(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = (string) $request->header('Stripe-Signature', '');
        $secret = (string) config('services.stripe.webhook_secret');
        if ($secret === '' || ! $this->hasValidStripeSignature($rawBody, $signature, $secret)) {
            return response()->json(['success' => false, 'message' => 'Signature Stripe invalide.'], 401);
        }

        $event = json_decode($rawBody, true);
        if (! is_array($event)) {
            return response()->json(['success' => false, 'message' => 'Événement Stripe invalide.'], 400);
        }

        $eventType = $event['type'] ?? null;
        if (! in_array($eventType, ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'payment_intent.succeeded'], true)) {
            return response()->json(['success' => true, 'received' => true], 200);
        }

        $session = $event['data']['object'] ?? [];
        $metadata = $session['metadata'] ?? [];
        $enrollmentId = $metadata['enrollment_id'] ?? $session['client_reference_id'] ?? null;
        $expectedAmount = filter_var($metadata['expected_amount'] ?? null, FILTER_VALIDATE_INT);
        $expectedCurrency = $metadata['currency'] ?? null;
        $paymentSucceeded = $eventType === 'payment_intent.succeeded'
            ? ($session['status'] ?? null) === 'succeeded'
            : ($session['payment_status'] ?? null) === 'paid';
        $receivedAmount = $eventType === 'payment_intent.succeeded'
            ? ($session['amount_received'] ?? 0)
            : ($session['amount_total'] ?? 0);

        if (! $paymentSucceeded
            || $expectedAmount === false
            || (int) $receivedAmount !== $expectedAmount
            || strtolower((string) ($session['currency'] ?? '')) !== strtolower((string) $expectedCurrency)) {
            return response()->json(['success' => false, 'message' => 'Les détails du paiement Stripe ne correspondent pas.'], 422);
        }

        $enrollment = Enrollment::find($enrollmentId);
        if (! $enrollment) {
            return response()->json(['success' => false, 'message' => 'Inscription introuvable.'], 404);
        }

        if ($enrollment->payment_status !== 'paid') {
            $enrollment->update(['payment_status' => 'paid', 'status' => 'active']);
        }

        return response()->json(['success' => true, 'received' => true], 200);
    }

    public function paymentWebhook(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $providedSignature = (string) $request->header('X-Webhook-Signature', '');
        $secret = (string) config('services.webhook.secret');
        $expectedSignature = 'sha256='.hash_hmac('sha256', $rawBody, $secret);

        if ($providedSignature === '' || ! hash_equals($expectedSignature, $providedSignature)) {
            return response()->json(['success' => false, 'message' => 'Signature invalide'], 401);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload) || ($payload['event'] ?? null) !== 'payment.succeeded') {
            return response()->json(['success' => false, 'data' => null, 'message' => 'Événement de paiement non pris en charge.'], 422);
        }

        $enrollment = Enrollment::find(data_get($payload, 'data.enrollment_id'));
        if (! $enrollment) {
            return response()->json(['success' => false, 'data' => null, 'message' => 'Inscription introuvable.'], 404);
        }

        $enrollment->update(['payment_status' => 'paid', 'status' => 'active']);

        return response()->json(['success' => true, 'received' => true], 200);
    }

    private function hasValidStripeSignature(string $payload, string $header, string $secret): bool
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't') $timestamp = $value;
            if ($key === 'v1') $signatures[] = $value;
        }

        if (! ctype_digit((string) $timestamp) || abs(time() - (int) $timestamp) > 300 || $signatures === []) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) return true;
        }

        return false;
    }

    private function validationError($validator): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'Validation échouée', 'errors' => $validator->errors()], 422);
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['success' => false, 'data' => null, 'message' => 'Inscription introuvable.'], 404);
    }
}
