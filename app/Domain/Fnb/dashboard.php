<?php

/*
 * F&B dashboard routes (ADR-0001, P4-02). Included from routes/tenant/web.php inside the
 * dashboard group, behind capability:fnb.modifier.manage, so every route also keeps auth,
 * verified, password.changed and outlet. Route names and URIs are a contract with the
 * React pages (Ziggy) and must not change.
 */

use App\Domain\Fnb\Http\Controllers\ModifierGroupController;
use Illuminate\Support\Facades\Route;

Route::resource('modifier-groups', ModifierGroupController::class)
    ->except(['show'])
    ->middlewareFor('index', 'permission:modifiers-access')
    ->middlewareFor(['create', 'store'], 'permission:modifiers-create')
    ->middlewareFor(['edit', 'update'], 'permission:modifiers-update')
    ->middlewareFor('destroy', 'permission:modifiers-delete');
