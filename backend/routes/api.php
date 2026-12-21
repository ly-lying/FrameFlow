<?php
return [
    '/api/v1/generation' => ['GET' => [GenerationController::class, 'mode']],
    '/api/v1/health' => ['GET' => [HealthController::class, 'show']],
    '/api/v1/projects' => [
        'GET' => [ProjectController::class, 'index'],
        'POST' => [ProjectController::class, 'create'],
    ],
    '/api/v1/projects/{id}' => [
        'GET' => [ProjectController::class, 'show'],
        'PATCH' => [ProjectController::class, 'update'],
        'DELETE' => [ProjectController::class, 'delete'],
    ],
    '/api/v1/projects/{id}/scripts' => [
        'GET' => [ScriptController::class, 'index'],
        'POST' => [ScriptController::class, 'create'],
    ],
    '/api/v1/projects/{id}/scripts/{scriptId}' => [
        'GET' => [ScriptController::class, 'show'],
        'PATCH' => [ScriptController::class, 'update'],
        'DELETE' => [ScriptController::class, 'delete'],
    ],
    '/api/v1/projects/{id}/scripts/{scriptId}/storyboards' => [
        'GET' => [StoryboardController::class, 'index'],
        'POST' => [StoryboardController::class, 'create'],
        'PATCH' => [StoryboardController::class, 'batch'],
    ],
    '/api/v1/projects/{id}/scripts/{scriptId}/storyboards/order' => [
        'PUT' => [StoryboardController::class, 'order'],
    ],
    '/api/v1/projects/{id}/scripts/{scriptId}/storyboards/{shotId}' => [
        'GET' => [StoryboardController::class, 'show'],
        'PATCH' => [StoryboardController::class, 'update'],
        'DELETE' => [StoryboardController::class, 'delete'],
    ],
    '/api/v1/projects/{id}/scripts/{scriptId}/storyboards/preview' => [
        'POST' => [GenerationController::class, 'preview'],
    ],
    '/api/v1/projects/{id}/scripts/{scriptId}/storyboards/confirm' => [
        'POST' => [GenerationController::class, 'confirm'],
    ],
];
