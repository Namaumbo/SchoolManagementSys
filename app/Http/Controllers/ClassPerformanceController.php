<?php

namespace App\Http\Controllers;

use App\Services\ClassPerformanceService;
use Illuminate\Http\JsonResponse;

class ClassPerformanceController extends Controller
{
    public function __construct(private ClassPerformanceService $classPerformance)
    {
    }

    public function show(int $id): JsonResponse
    {
        return $this->classPerformance->show($id);
    }

    public function trends(int $id): JsonResponse
    {
        return $this->classPerformance->trends($id);
    }
}
