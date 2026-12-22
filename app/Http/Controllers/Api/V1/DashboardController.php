<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Instructor;
use App\Models\Student;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'students' => Student::query()->orderBy('id')->limit(100)->get(),
                'courses' => Course::query()->with('instructor')->withCount('enrollments')->orderBy('price')->limit(100)->get(),
                'instructors' => Instructor::query()->orderBy('id')->limit(100)->get(),
                'enrollments' => Enrollment::query()
                    ->with(['student:id,name,email', 'course:id,title'])
                    ->orderBy('id')
                    ->limit(100)
                    ->get(),
            ],
            'message' => 'Données du tableau de bord récupérées.',
        ]);
    }
}
