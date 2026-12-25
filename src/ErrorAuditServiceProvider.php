<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit;

use Aaix\LaravelErrorAudit\Charts\GdChartRenderer;
use Aaix\LaravelErrorAudit\Console\SendErrorAuditCmd;
use Aaix\LaravelErrorAudit\Contracts\ChartRenderer;
use Aaix\LaravelErrorAudit\Http\PreviewErrorAuditController;
use Aaix\LaravelErrorAudit\Parsing\StackFrameNormaliser;
use Aaix\LaravelErrorAudit\Redaction\IssueRedactor;
use Aaix\LaravelErrorAudit\Redaction\LogRedactor;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ErrorAuditServiceProvider extends ServiceProvider
{
   public function register(): void
   {
      $this->mergeConfigFrom(__DIR__.'/../config/error-audit.php', 'error-audit');

      $this->app->singleton(ErrorAudit::class, fn ($app): ErrorAudit => new ErrorAudit(
         $app->make(ConfigRepository::class)
      ));

      $this->app->scoped(LogRedactor::class, function ($app): LogRedactor {
         $errorAudit = $app->make(ErrorAudit::class);

         return new LogRedactor(
            entropyThreshold: (int) $errorAudit->value('redaction.entropy_threshold', 24),
            discardAboveMaskedRatio: (float) $errorAudit->value('redaction.discard_above_masked_ratio', 0.5),
            extraPatterns: (array) $errorAudit->value('redaction.extra_patterns', []),
         );
      });

      $this->app->scoped(IssueRedactor::class, fn ($app): IssueRedactor => new IssueRedactor(
         redactor: $app->make(LogRedactor::class),
         frames: $app->make(StackFrameNormaliser::class),
         contextLevel: $app->make(ErrorAudit::class)->contextLevel(),
      ));

      $this->app->scoped(ChartRenderer::class, function ($app): ChartRenderer {
         $errorAudit = $app->make(ErrorAudit::class);

         return new GdChartRenderer(
            logger: $app->make('log'),
            width: (int) $errorAudit->value('chart.width', 600),
            height: (int) $errorAudit->value('chart.height', 200),
            fontPath: $errorAudit->value('chart.font_path'),
         );
      });
   }

   public function boot(): void
   {
      $this->loadViewsFrom(__DIR__.'/../resources/views', 'error-audit');
      $this->registerPreviewRoute();

      if ($this->app->runningInConsole()) {
         $this->commands([
            SendErrorAuditCmd::class,
         ]);

         $this->publishes([
            __DIR__.'/../config/error-audit.php' => config_path('error-audit.php'),
         ], 'error-audit-config');

         $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/error-audit'),
         ], 'error-audit-views');
      }
   }

   private function registerPreviewRoute(): void
   {
      $errorAudit = $this->app->make(ErrorAudit::class);

      if (! $errorAudit->value('preview.enabled', false)) {
         return;
      }

      Route::middleware((array) $errorAudit->value('preview.middleware', ['web']))
         ->get(
            (string) $errorAudit->value('preview.path', 'error-audit/preview'),
            PreviewErrorAuditController::class,
         )
         ->name('error-audit.preview');
   }
}
