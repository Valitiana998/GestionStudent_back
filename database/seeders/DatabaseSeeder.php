<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Student;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Instructor;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
        ]);

        $students = collect([
            ['name' => 'Aina Rakoto', 'email' => 'aina.rakoto@example.com', 'phone' => '+261340000001', 'enrolled_at' => '2026-12-15'],
            ['name' => 'Mialy Razafy', 'email' => 'mialy.razafy@example.com', 'phone' => '+261340000002', 'enrolled_at' => '2026-12-15'],
            ['name' => 'Toky Andria', 'email' => 'toky.andria@example.com', 'phone' => '+261340000003', 'enrolled_at' => '2026-12-16'],
            ['name' => 'Sitraka Rabe', 'email' => 'sitraka.rabe@example.com', 'phone' => '+261340000004', 'enrolled_at' => '2026-12-16'],
        ]);
        $studentModels = $students->map(fn (array $student) => Student::create($student));

        $instructorModels = collect([
            ['name' => 'Ladina Sedera', 'email' => 'ladina.sedera@example.com', 'specialty' => 'Développement web'],
            ['name' => 'Jean Razaf', 'email' => 'jean.razaf@example.com', 'specialty' => 'Base de données'],
            ['name' => 'Noro Rakoto', 'email' => 'noro.rakoto@example.com', 'specialty' => 'Cybersécurité'],
        ])->map(fn (array $instructor) => Instructor::create($instructor));

        $courseModels = collect([
            ['title' => 'Laravel Avancé', 'description' => null, 'price' => 5000, 'duration_hours' => 40, 'instructor_id' => $instructorModels[0]->id],
            ['title' => 'React Full Stack', 'description' => null, 'price' => 6000, 'duration_hours' => 50, 'instructor_id' => $instructorModels[0]->id],
            ['title' => 'SQL pour la Data', 'description' => null, 'price' => 4500, 'duration_hours' => 30, 'instructor_id' => $instructorModels[1]->id],
            ['title' => 'Administration PostgreSQL', 'description' => null, 'price' => 5500, 'duration_hours' => 35, 'instructor_id' => $instructorModels[1]->id],
            ['title' => 'Sécurité des APIs', 'description' => null, 'price' => 7000, 'duration_hours' => 45, 'instructor_id' => $instructorModels[2]->id],
        ])->map(fn (array $course) => Course::create($course));

        foreach ([
            [0, 0, 'active', 'paid'],
            [0, 1, 'pending', 'unpaid'],
            [1, 0, 'completed', 'paid'],
            [1, 2, 'active', 'paid'],
            [2, 4, 'pending', 'unpaid'],
            [3, 3, 'active', 'unpaid'],
        ] as [$studentIndex, $courseIndex, $status, $paymentStatus]) {
            Enrollment::create([
                'student_id' => $studentModels[$studentIndex]->id,
                'course_id' => $courseModels[$courseIndex]->id,
                'status' => $status,
                'payment_status' => $paymentStatus,
            ]);
        }
    }
}
