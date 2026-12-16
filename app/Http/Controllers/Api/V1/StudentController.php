<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\Enrollment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class StudentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'name' => ['sometimes', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation échouée',
                'errors' => $validator->errors(),
            ], 422);
        }

        $perPage = (int) $request->query('per_page', 15);
        $students = Student::query()
            ->when($request->filled('name'), fn ($query) => $query->where('name', 'like', '%'.$request->query('name').'%'))
            ->orderBy('id')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $students->items(),
            'meta' => [
                'total' => $students->total(),
                'current_page' => $students->currentPage(),
                'last_page' => $students->lastPage(),
                'per_page' => $students->perPage(),
            ],
            'message' => 'Liste des étudiants récupérée.',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:students,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'enrolled_at' => ['nullable', 'date'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation échouée',
                'errors' => $validator->errors(),
            ], 422);
        }

        $student = Student::query()->create($validator->validated());

        return response()->json([
            'success' => true,
            'data' => $student,
            'message' => 'Étudiant créé avec succès.',
        ], 201);
    }

    public function show(string $id): JsonResponse
    {
        $student = Student::query()->find($id);

        if (! $student) {
            return $this->notFound();
        }

        return response()->json([
            'success' => true,
            'data' => [...$student->toArray(), 'enrollments' => $student->enrollments()->with('course:id,title')->get()],
            'message' => 'Étudiant récupéré avec succès.',
        ]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $student = Student::query()->find($id);

        if (! $student) {
            return $this->notFound();
        }

        $validator = Validator::make($request->all(), [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', 'unique:students,email,'.$student->id],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'enrolled_at' => ['sometimes', 'nullable', 'date'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation échouée',
                'errors' => $validator->errors(),
            ], 422);
        }

        $student->update($validator->validated());

        return response()->json([
            'success' => true,
            'data' => $student->refresh(),
            'message' => 'Étudiant modifié avec succès.',
        ]);
    }

    public function destroy(string $id): JsonResponse
    {
        $student = Student::query()->find($id);

        if (! $student) {
            return $this->notFound();
        }

        $student->delete();

        return response()->json(null, 204);
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'data' => null,
            'message' => 'Étudiant introuvable.',
        ], 404);
    }
}