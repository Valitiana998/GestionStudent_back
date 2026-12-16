<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Course;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CourseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'instructor_id' => ['sometimes', 'integer', 'exists:instructors,id'],
            'sort' => ['sometimes', 'in:price,title,duration_hours'],
            'direction' => ['sometimes', 'in:asc,desc'],
        ]);
        if ($validator->fails()) return $this->validationError($validator);

        $perPage = (int) $request->query('per_page', 15);
        $sort = $request->query('sort', 'id');
        $direction = $request->query('direction', 'asc');
        $courses = Course::query()
            ->with('instructor')
            ->when($request->filled('instructor_id'), fn ($q) => $q->where('instructor_id', $request->integer('instructor_id')))
            ->orderBy($sort, $direction)
            ->paginate($perPage);

        return $this->paginated($courses, 'Liste des cours récupérée.');
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'duration_hours' => ['required', 'integer', 'min:1'],
            'instructor_id' => ['required', 'integer', 'exists:instructors,id'],
        ]);
        if ($validator->fails()) return $this->validationError($validator);

        $course = Course::create($validator->validated())->load('instructor');
        return response()->json(['success' => true, 'data' => $course, 'message' => 'Cours créé avec succès.'], 201);
    }

    public function show(string $id): JsonResponse
    {
        $course = Course::with('instructor')->withCount('enrollments')->find($id);
        if (! $course) return $this->notFound();
        return response()->json(['success' => true, 'data' => $course, 'message' => 'Cours récupéré avec succès.']);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $course = Course::find($id);
        if (! $course) return $this->notFound();

        $validator = Validator::make($request->all(), [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'price' => ['sometimes', 'required', 'numeric', 'min:0'],
            'duration_hours' => ['sometimes', 'required', 'integer', 'min:1'],
            'instructor_id' => ['sometimes', 'required', 'integer', 'exists:instructors,id'],
        ]);
        if ($validator->fails()) return $this->validationError($validator);

        $course->update($validator->validated());
        return response()->json(['success' => true, 'data' => $course->refresh()->load('instructor'), 'message' => 'Cours modifié avec succès.']);
    }

    public function destroy(string $id): JsonResponse
    {
        $course = Course::find($id);
        if (! $course) return $this->notFound();

        if ($course->enrollments()->where('status', 'active')->exists()) {
            return response()->json(['success' => false, 'data' => null, 'message' => 'Impossible de supprimer ce cours : des inscriptions actives existent.'], 409);
        }

        $course->delete();
        return response()->json(null, 204);
    }

    public function generateDescription(string $id): JsonResponse
    {
        $course = Course::with('instructor')->find($id);
        if (! $course) return $this->notFound();
        if (filled($course->description)) {
            return response()->json(['success' => true, 'data' => ['description' => $course->description], 'message' => 'Description existante retournée.']);
        }

        $apiKey = env('OPENAI_API_KEY');
        $baseUrl = rtrim(env('OPENAI_BASE_URL', 'https://api.openai.com/v1'), '/');
        $model = env('OPENAI_MODEL', 'gpt-4o-mini');
        if (! $apiKey) return $this->aiUnavailable('Clé API IA non configurée.');

        try {
            $response = Http::timeout(30)->withToken($apiKey)->post($baseUrl.'/chat/completions', [
                'model' => $model,
                'messages' => [
                    ['role' => 'system', 'content' => 'Tu es un expert en marketing de formation. Tu rédiges des descriptions courtes et percutantes pour des pages de cours en ligne. Réponds uniquement en français. Maximum 4 phrases.'],
                    ['role' => 'user', 'content' => "Génère une description marketing pour ce cours :\nTitre : {$course->title}\nDurée : {$course->duration_hours} heures\nFormateur spécialisé en : {$course->instructor->specialty}"],
                ],
                'temperature' => 0.7,
            ]);
        } catch (\Throwable $exception) {
            return $this->aiUnavailable('Le fournisseur IA est indisponible.');
        }

        if ($response->failed()) return $this->aiUnavailable('Le fournisseur IA a refusé la génération ou a dépassé son quota.');
        $description = data_get($response->json(), 'choices.0.message.content');
        if (! is_string($description) || trim($description) === '') return $this->aiUnavailable('Réponse IA invalide.');

        $course->update(['description' => trim($description)]);
        return response()->json(['success' => true, 'data' => ['description' => $course->description], 'message' => 'Description générée avec succès.']);
    }

    public function description(string $id): JsonResponse
    {
        $course = Course::find($id);
        if (! $course) return $this->notFound();
        if (! filled($course->description)) {
            return response()->json(['success' => false, 'data' => null, 'message' => 'Aucune description générée pour ce cours.'], 404);
        }
        return response()->json(['success' => true, 'data' => ['description' => $course->description], 'message' => 'Description récupérée.']);
    }

    public function streamDescription(string $id): StreamedResponse
    {
        $course = Course::find($id);
        if (! $course) {
            abort(404);
        }
        $text = $course->description ?: 'Aucune description générée pour ce cours.';
        return response()->stream(function () use ($text): void {
            foreach (str_split($text, 20) as $part) {
                echo "data: ".json_encode(['text' => $part], JSON_UNESCAPED_UNICODE)."\n\n";
                if (ob_get_level() > 0) ob_flush();
                flush();
            }
            echo "data: [DONE]\n\n";
        }, 200, ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache', 'X-Accel-Buffering' => 'no']);
    }

    private function paginated($paginator, string $message): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $paginator->items(), 'meta' => ['total' => $paginator->total(), 'current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'per_page' => $paginator->perPage()], 'message' => $message]);
    }

    private function validationError($validator): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'Validation échouée', 'errors' => $validator->errors()], 422);
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['success' => false, 'data' => null, 'message' => 'Cours introuvable.'], 404);
    }

    private function aiUnavailable(string $message): JsonResponse
    {
        return response()->json(['success' => false, 'data' => null, 'message' => $message], 503);
    }
}
