<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/field/{any?}', function () {
    return view('field');
})->where('any', '.*')->name('field.app');
