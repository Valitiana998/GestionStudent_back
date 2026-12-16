<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
            'payment_status' => ['sometimes', 'in:unpaid,paid'],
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

    public function paymentWebhook(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $provided = (string) $request->header('X-Webhook-Signature', '');
        $secret = env('WEBHOOK_SECRET', 'secret_examen_2027');
        $expected = 'sha256='.hash_hmac('sha256', $rawBody, $secret);

        if ($provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json(['success' => false, 'message' => 'Signature invalide'], 401);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload) || ($payload['event'] ?? null) !== 'payment.succeeded') {
            return response()->json(['success' => false, 'data' => null, 'message' => 'Événement de paiement non pris en charge.'], 422);
        }

        $enrollmentId = data_get($payload, 'data.enrollment_id');
        $enrollment = Enrollment::find($enrollmentId);
        if (! $enrollment) {
            return response()->json(['success' => false, 'data' => null, 'message' => 'Inscription introuvable.'], 404);
        }

        $enrollment->update(['payment_status' => 'paid', 'status' => 'active']);
        return response()->json(['success' => true, 'received' => true], 200);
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
