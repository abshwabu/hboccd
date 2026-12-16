<?php

namespace App\Modules\Documents;

use App\Modules\Documents\Contracts\DocumentPrinterContract;
use App\Modules\Documents\Services\DocumentPrinterService;
use App\Modules\Documents\Services\QrCodeGenerator;
use Illuminate\Support\ServiceProvider;

class DocumentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(QrCodeGenerator::class);
        $this->app->singleton(DocumentPrinterService::class);
        $this->app->alias(DocumentPrinterService::class, DocumentPrinterContract::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'documents');
        $this->loadRoutesFrom(__DIR__.'/Routes/web.php');
    }
}
