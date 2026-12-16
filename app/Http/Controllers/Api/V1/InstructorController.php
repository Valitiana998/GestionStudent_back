<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Instructor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class InstructorController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => Instructor::query()->orderBy('id')->paginate(100)->items(),
            'meta' => ['total' => Instructor::count(), 'current_page' => 1, 'last_page' => 1, 'per_page' => 100],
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
