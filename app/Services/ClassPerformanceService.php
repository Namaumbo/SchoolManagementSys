<?php

namespace App\Services;

use App\Models\Assessment;
use App\Models\GradingScale;
use App\Models\Level;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class ClassPerformanceService
{
    public function show(int $id): JsonResponse
    {
        $class = Level::with('students:id,firstname,surname,level_id')->find($id);

        if (!$class) {
            return response()->json([
                'message' => 'Class not found',
            ], 404);
        }

        $scales = $this->scalesForClass($class->className);
        $passMark = $this->passMark($scales);
        $rows = $this->scoreRows($class);
        $current = $this->currentTermRows($rows);

        $studentAverages = $this->studentAverages($current);
        $subjectPerformance = $this->subjectPerformance($current, $passMark);

        $gradedStudents = $studentAverages->count();
        $passingStudents = $studentAverages
            ->filter(fn (array $student) => $student['averageScore'] >= $passMark)
            ->count();

        $topStudents = $studentAverages
            ->sortByDesc('averageScore')
            ->take(10)
            ->values()
            ->map(fn (array $student) => [
                'name' => $student['name'],
                'averageScore' => $student['averageScore'],
            ]);

        return response()->json([
            'averageScore' => $gradedStudents > 0
                ? round($studentAverages->avg('averageScore'), 1)
                : 0,
            'passRate' => $gradedStudents > 0
                ? round(($passingStudents / $gradedStudents) * 100, 1)
                : 0,
            'totalStudents' => $class->students->count(),
            'topPerformer' => $topStudents->first()['name'] ?? 'N/A',
            'subjectPerformance' => $subjectPerformance,
            'topStudents' => $topStudents,
            'gradeDistribution' => $this->gradeDistribution($studentAverages, $scales),
        ]);
    }

    public function trends(int $id): JsonResponse
    {
        $class = Level::with('students:id,level_id')->find($id);

        if (!$class) {
            return response()->json([
                'message' => 'Class not found',
            ], 404);
        }

        $byTerm = $this->scoreRows($class)
            ->groupBy('term')
            ->map(function (Collection $rows, string $term) {
                return [
                    'label' => $term,
                    'order' => $rows->first()['order'],
                    'score' => round($rows->avg('score'), 1),
                ];
            })
            ->sortBy([
                ['order', 'asc'],
                ['label', 'asc'],
            ])
            ->values();

        return response()->json([
            'labels' => $byTerm->pluck('label')->all(),
            'scores' => $byTerm->pluck('score')->all(),
        ]);
    }

    private function scoreRows(Level $class): Collection
    {
        $studentIds = $class->students->pluck('id');

        if ($studentIds->isEmpty()) {
            return collect();
        }

        return Assessment::query()
            ->whereIn('student_id', $studentIds)
            ->whereNotNull('averageScore')
            ->with([
                'student:id,firstname,surname',
                'subject:id,name',
            ])
            ->get()
            ->groupBy(function (Assessment $assessment) {
                return $assessment->student_id
                    . ':' . $assessment->subject_id
                    . ':' . $this->termKey($assessment->schoolTerm);
            })
            ->map(function (Collection $rows) {
                $assessment = $rows->first();
                $student = $assessment->student;

                return [
                    'student_id' => $assessment->student_id,
                    'subject_id' => $assessment->subject_id,
                    'subject' => $assessment->subject->name ?? 'Subject',
                    'name' => trim(($student->firstname ?? '') . ' ' . ($student->surname ?? '')) ?: 'Unknown',
                    'term' => $this->termLabel($assessment->schoolTerm),
                    'order' => $this->termOrder($assessment->schoolTerm),
                    'score' => round($rows->avg('averageScore'), 1),
                ];
            })
            ->values();
    }

    private function currentTermRows(Collection $rows): Collection
    {
        if ($rows->isEmpty()) {
            return $rows;
        }

        $latestOrder = $rows->max('order');

        return $rows
            ->where('order', $latestOrder)
            ->groupBy(fn (array $row) => $row['student_id'] . ':' . $row['subject_id'])
            ->map(function (Collection $group) {
                $row = $group->first();
                $row['score'] = round($group->avg('score'), 1);

                return $row;
            })
            ->values();
    }

    private function studentAverages(Collection $rows): Collection
    {
        return $rows
            ->groupBy('student_id')
            ->map(function (Collection $scores) {
                return [
                    'name' => $scores->first()['name'],
                    'averageScore' => round($scores->avg('score'), 1),
                ];
            })
            ->values();
    }

    private function subjectPerformance(Collection $rows, float $passMark): array
    {
        return $rows
            ->groupBy('subject_id')
            ->map(function (Collection $scores) use ($passMark) {
                $graded = $scores->count();
                $passing = $scores->filter(fn (array $row) => $row['score'] >= $passMark)->count();

                return [
                    'subject' => $scores->first()['subject'],
                    'averageScore' => round($scores->avg('score'), 1),
                    'passRate' => $graded > 0 ? round(($passing / $graded) * 100, 1) : 0,
                ];
            })
            ->sortBy('subject')
            ->values()
            ->all();
    }

    private function gradeDistribution(Collection $studentAverages, Collection $scales): array
    {
        $distribution = [];

        foreach ($scales->sortByDesc('min_score') as $scale) {
            $distribution[$scale->grade] = 0;
        }

        if ($distribution === []) {
            $distribution = ['A' => 0, 'B' => 0, 'C' => 0, 'D' => 0, 'F' => 0];
        }

        foreach ($studentAverages as $student) {
            $grade = $this->gradeForScore($student['averageScore'], $scales);
            if (!array_key_exists($grade, $distribution)) {
                $distribution[$grade] = 0;
            }
            $distribution[$grade]++;
        }

        return $distribution;
    }

    private function scalesForClass(string $className): Collection
    {
        $band = 'junior';
        if (preg_match('/form\s*(\d+)/i', $className, $matches)) {
            $band = (int) $matches[1] >= 3 ? 'senior' : 'junior';
        }

        $scales = GradingScale::where('level', $band)
            ->orderBy('min_score')
            ->get();

        if ($scales->isNotEmpty()) {
            return $scales;
        }

        $defaults = $band === 'senior'
            ? [
                ['min_score' => 0, 'max_score' => 44, 'grade' => 'F', 'analysis' => 'Fail'],
                ['min_score' => 45, 'max_score' => 54, 'grade' => 'E', 'analysis' => 'Pass'],
                ['min_score' => 55, 'max_score' => 64, 'grade' => 'D', 'analysis' => 'Credit'],
                ['min_score' => 65, 'max_score' => 74, 'grade' => 'C', 'analysis' => 'Good'],
                ['min_score' => 75, 'max_score' => 84, 'grade' => 'B', 'analysis' => 'Very Good'],
                ['min_score' => 85, 'max_score' => 100, 'grade' => 'A', 'analysis' => 'Excellent'],
            ]
            : [
                ['min_score' => 0, 'max_score' => 39, 'grade' => 'F', 'analysis' => 'Fail'],
                ['min_score' => 40, 'max_score' => 54, 'grade' => 'D', 'analysis' => 'Pass'],
                ['min_score' => 55, 'max_score' => 64, 'grade' => 'C', 'analysis' => 'Good'],
                ['min_score' => 65, 'max_score' => 74, 'grade' => 'B', 'analysis' => 'Very Good'],
                ['min_score' => 75, 'max_score' => 100, 'grade' => 'A', 'analysis' => 'Excellent'],
            ];

        return collect($defaults)->map(fn (array $row) => (object) $row);
    }

    private function passMark(Collection $scales): float
    {
        $passing = $scales->filter(function ($scale) {
            return strcasecmp((string) $scale->analysis, 'Fail') !== 0
                && strcasecmp((string) $scale->grade, 'F') !== 0;
        });

        if ($passing->isEmpty()) {
            return 40;
        }

        return (float) $passing->min('min_score');
    }

    private function gradeForScore(float $score, Collection $scales): string
    {
        $rounded = (int) round($score);

        foreach ($scales as $scale) {
            if ($rounded >= $scale->min_score && $rounded <= $scale->max_score) {
                return (string) $scale->grade;
            }
        }

        return 'F';
    }

    private function termKey(?string $term): string
    {
        return strtolower(trim((string) $term));
    }

    private function termLabel(?string $term): string
    {
        $value = trim((string) $term);

        return match ($this->termOrder($value)) {
            1 => 'First Term',
            2 => 'Second Term',
            3 => 'Third Term',
            default => $value !== '' ? $value : 'Unspecified',
        };
    }

    private function termOrder(?string $term): int
    {
        $value = strtolower(trim((string) $term));

        if ($value === '') {
            return 0;
        }

        if (str_contains($value, 'first') || preg_match('/\b1\b/', $value) || str_contains($value, 'term1')) {
            return 1;
        }

        if (str_contains($value, 'second') || preg_match('/\b2\b/', $value) || str_contains($value, 'term2')) {
            return 2;
        }

        if (str_contains($value, 'third') || preg_match('/\b3\b/', $value) || str_contains($value, 'term3')) {
            return 3;
        }

        return 4;
    }
}
