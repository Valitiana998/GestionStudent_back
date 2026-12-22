<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Instructor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class InstructorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'name' => ['sometimes', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $instructors = Instructor::query()
            ->when($request->filled('name'), fn ($query) => $query->where('name', 'like', '%'.$request->query('name').'%'))
            ->orderBy('id')
            ->paginate((int) $request->query('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => $instructors->items(),
            'meta' => [
                'total' => $instructors->total(),
                'current_page' => $instructors->currentPage(),
                'last_page' => $instructors->lastPage(),
                'per_page' => $instructors->perPage(),
            ],
            'message' => 'Liste des formateurs récupérée.',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:instructors,email'],
            'specialty' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $instructor = Instructor::create($validator->validated());

        return response()->json(['success' => true, 'data' => $instructor, 'message' => 'Formateur créé avec succès.'], 201);
    }

    private function validationError($validator): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'Validation échouée', 'errors' => $validator->errors()], 422);
    }
}
