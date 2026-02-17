<?php
use App\Http\Controllers\ProjectControllers\OrganizationClientController;
use App\Http\Controllers\ProjectControllers\OrganizationClientContactController;
use App\Http\Controllers\ProjectControllers\OrganizationProjectCategoryController;
use App\Http\Controllers\ProjectControllers\OrganizationProjectController;
use App\Http\Controllers\ProjectControllers\OrganizationProjectMilestoneController;
use App\Http\Controllers\ProjectControllers\OrganizationProjectMilestoneTemplatesController;
use App\Http\Controllers\ProjectControllers\OrganizationProjectSubCategoriesController;
use App\Http\Controllers\ProjectControllers\OrganizationProjectTemplatesController;
use App\Http\Controllers\ProjectControllers\OrganizationProjectTemplatesTasksController;
use App\Http\Controllers\ProjectControllers\OrganizationProjectTaskCategoryController;
use App\Http\Controllers\ProjectControllers\OrganizationProjectTaskController;
use App\Http\Controllers\ProjectControllers\OrganizationProjectTaskRecurrenceController;
use App\Http\Controllers\ProjectControllers\OrganizationProjectTaskScheduleController;
use App\Http\Controllers\ProjectControllers\OrganizationProjectTaskTemplateController;
use App\Http\Controllers\ProjectControllers\OrganizationProjectTaskSubCategoryController;
use App\Http\Controllers\ProjectControllers\OrganizationProjectTaskTypeController;
use App\Http\Controllers\ProjectControllers\OrganizationProjectTeamController;
use App\Http\Controllers\ProjectControllers\OrganizationProjectTeamMemberController;
use App\Http\Controllers\ProjectControllers\OrganizationProjectTypeController;
use App\Http\Controllers\ProjectControllers\OrganizationTaskTimeLogController;
use App\Http\Controllers\ProjectControllers\OrganizationTaskScheduleTimeLogController;
use Illuminate\Support\Facades\Route;



Route::get('/test-api', function () {
    return response()->json([
        'success' => true,
        'message' => 'Test API is working successfully!',
        'data' => [
            'name' => 'Bhavesh',
            'project' => 'HR ERP',
            'date' => now()->toDateTimeString()
        ]
    ]);
});










Route::prefix('project-management')->group(function () {

    Route::middleware('auth:applicationusers')->group(function () {

        Route::get('clients/view/{id}', [OrganizationClientController::class, "viewDetail"]);
        Route::apiResource('clients', OrganizationClientController::class);
        Route::apiResource('client-contacts', OrganizationClientContactController::class);

        Route::apiResource('project-types', OrganizationProjectTypeController::class);
        Route::apiResource('project-categories', OrganizationProjectCategoryController::class);
        Route::apiResource('project-sub-categories', OrganizationProjectSubCategoriesController::class);  // 
        Route::apiResource('project-templates', OrganizationProjectTemplatesController::class);  // 
        Route::apiResource('project-template-milestone', OrganizationProjectMilestoneTemplatesController::class);
        Route::apiResource('project-template-tasks', OrganizationProjectTemplatesTasksController::class);      
        Route::apiResource('project-task-schedule', OrganizationProjectTaskScheduleController::class); 

        Route::apiResource('projects', OrganizationProjectController::class);
        Route::apiResource('project-teams', OrganizationProjectTeamController::class);
        Route::apiResource('project-team-members', OrganizationProjectTeamMemberController::class);
        Route::apiResource('project-milestone', OrganizationProjectMilestoneController::class);

        Route::post('project-tasks/update-task', [OrganizationProjectTaskController::class, 'updateTimeLog']);
        Route::post('project-tasks/update-task-v1', [OrganizationProjectTaskController::class, 'updateTimeLog_v1']);
        Route::get('project-tasks/employee-tasks-latest', [OrganizationProjectTaskController::class, 'getTasksByEmployeeLatestLog']);
        Route::get('project-tasks/employee-tasks-latest-v1', [OrganizationProjectTaskController::class, 'getTasksByEmployeeLatestLog_v1']);
        Route::get('project-tasks/employee-tasks', [OrganizationProjectTaskController::class, 'getEmployeeTasks']);
        Route::get('project-tasks/employee-tasks-v1', [OrganizationProjectTaskController::class, 'getEmployeeTasks_v1']);
        Route::post('/project-tasks/swap-order', [OrganizationProjectTaskController::class, 'swapOrder']);
        Route::post('project-tasks/store-v1', [OrganizationProjectTaskController::class, 'store_v1']);
        Route::put('project-tasks/update-v1/{id}', [OrganizationProjectTaskController::class, 'update_v1']);
        Route::apiResource('project-tasks', OrganizationProjectTaskController::class);

        Route::apiResource('project-task-recurrence', OrganizationProjectTaskRecurrenceController::class);
        Route::apiResource('project-task-template', OrganizationProjectTaskTemplateController::class);
        Route::apiResource('project-task-category', OrganizationProjectTaskCategoryController::class);  //
        Route::apiResource('project-task-sub-category', OrganizationProjectTaskSubCategoryController::class);  //
        Route::apiResource('project-task-type', OrganizationProjectTaskTypeController::class);
        Route::apiResource('project-task-timelog', OrganizationTaskTimeLogController::class);
        Route::apiResource('project-task-schedule-timelog', OrganizationTaskScheduleTimeLogController::class);

    });

});







