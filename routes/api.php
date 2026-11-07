<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Models\User;
use App\Models\Subject;
use App\Models\Role;
use App\Models\Level;
use App\Models\Assessment;
use App\Models\Department;
use App\Models\Message;
use App\Models\Student;
use App\Models\Relationship;
use App\Models\Allocationable;
use App\Models\Payment;

use App\Http\Resources\DepartmentResource;
use App\Http\Resources\SubjectResource;
use App\Http\Resources\RoleResource;
use App\Http\Resources\UserResource;
use App\Http\Resources\ClassLevelResource;
use App\Http\Resources\AssessmentResource;
use App\Http\Resources\MessageResource;
use App\Http\Resources\StudentResource;
use App\Http\Resources\RelationshipResource;

use App\Http\Controllers\AssessmentController;
use App\Http\Controllers\SchoolReportController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\LevelController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\SchoolInformationController;
use App\Http\Controllers\ExaminationManagementController;
use App\Http\Controllers\ClassPerformanceController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/
Route::post('/login', [UserController::class, 'login']);

Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'message' => 'API is healthy',
]))->withoutMiddleware('throttle:api');




// Protected routes. School data is scoped from the authenticated user's school_id.
Route::middleware('auth:sanctum')->group(function () {
Route::post('/school-information', [SchoolInformationController::class, 'store']);


// 70% of the code is done
Route::controller(UserController::class)->group(function () {
    Route::get('/users', 'getUsers');
    Route::get('/department/{id}/users', 'getAllUsersFromEachDepartment');
    Route::post('/register-user', 'registerUser');
    Route::post('/register-user/{id}', 'UserToRoles');
    Route::get('/user/{id}', 'show');
    Route::put('/user/{id}', 'updateUser');
    Route::delete('/user/{id}', 'deleteUser');
    Route::get('/search/{key}', 'Search');
    Route::post('/logout', 'logout');
    Route::post('/allocation-subject-and-class/{userId}', 'allocationSubjectAndClass');
    Route::get('/user/{id}/allocations', 'getAllocationsForTeacher');
    Route::get('/get-all-allocations', 'getAllocationsForUser');
    Route::get('/get-allocations-in-database', 'getAllocationsInDatabase');
    Route::get('/get-teachers', 'getTeachers');
    Route::get('/user-login-timeline', 'getLoginTimeline');
});


Route::controller(DepartmentController::class)->group(function () {
    Route::get('/departments', 'getAll');
    Route::get('/department/head/{userId}/overview', 'getOverviewForHead');
    Route::get('/department/{id}', 'show');
    Route::post('/register-department', 'store');
    Route::get('/headOfDepartments', 'getHeadOfDepartments');
    Route::put('/department/{id}', 'update');
    Route::delete('/department/{id}', 'destroy');
    Route::post('/department/{id}/allocate', 'registerUsersToDepartment');
});

Route::controller(SubjectController::class)->group(function () {
    Route::post('/create-subject', 'store');
    Route::get('/subjects', 'getAll');
    Route::get('/subject/{id}', 'show');
    Route::put('/update-subject/{id}', 'update');
});

// http://127.0.0.1:8000/api/assessments?class=Form+3
Route::controller(RoleController::class)->group(function () {
    Route::get('/role/{id}', function ($role_name) {
        return new RoleResource(Role::findOrFail($role_name));
    });
    Route::put('/role/{id}', 'update');
    Route::delete('/role/{id}', 'destroy');
});

Route::controller(LevelController::class)->group(function () {
    Route::get('/classes', 'getClass');
    Route::get('/class/{id}', 'show');
    Route::post('/create-class', 'store');
    Route::put('/update-class/{id}', 'update');
    Route::delete('/delete-class/{id}', 'destroy');
    Route::get('/class/{id}/students', 'getStudentsByClass');
    Route::post('/class/{id}/students', 'assignStudentsToClass');
    Route::get('/class/{id}/usersAllocations', 'getUsersWithAllocations');
    Route::get('/class/{id}/performance', 'getClassPerformance');
});

Route::controller(AssessmentController::class)->group(function () {
    Route::get('/assessments', 'getAllAssessments');
    Route::put('/update-assessment', 'updateAssessment');
    Route::delete('/assessment', 'deleteAssessment');
});

Route::controller(SchoolReportController::class)->group(function () {
    Route::get('/schoolReport', 'store');
});

Route::controller(MessageController::class)->group(function () {
    Route::get('/messages', 'getAllMessages');
    Route::post('/create-message', 'store');
    Route::put('/message/{id}', 'update');
    Route::delete('/message/{id}', 'destroy');
});

Route::controller(PostController::class)->group(function () {
    Route::get('/posts', 'getAll');
});


// DONE FOR STUDENTs
Route::controller(StudentController::class)->group(function () {
    Route::get('/students', 'getAll');
    Route::post('/create-student', 'registerStudent');
    Route::put('/student/{id}', 'updateStudent');
    Route::delete('/student/{id}', 'deleteStudent');
    Route::post('/register-subject', 'registerSubject');
});

Route::controller(PaymentController::class)->group(function () {
    Route::post('/payments', 'feesToStudent');
});

Route::get('/roles', function () {
    return RoleResource::collection(Role::all());
});


Route::controller(SchoolInformationController::class)->group(function () {
    Route::get('/schools', 'getSchoolInformation');
});

Route::controller(ExaminationManagementController::class)->group(function () {
    Route::get('/examination-management', 'index');
    Route::put('/examination-settings', 'updateSettings');
    Route::post('/grading-scales', 'storeGradingScale');
    Route::put('/grading-scales/{id}', 'updateGradingScale');
    Route::delete('/grading-scales/{id}', 'destroyGradingScale');
});

Route::controller(ClassPerformanceController::class)->group(function () {
    Route::get('/performance/class/{id}', 'show');
    Route::get('/performance/class/{id}/trends', 'trends');
});

});