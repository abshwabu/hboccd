<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect('/admin')
        : redirect('/admin/login');
});

Route::get('/field/{any?}', function () {
    return view('field');
})->where('any', '.*')->name('field.app');
