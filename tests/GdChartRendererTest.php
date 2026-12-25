<?php

declare(strict_types=1);

use Aaix\LaravelErrorAudit\Charts\GdChartRenderer;
use Aaix\LaravelErrorAudit\Contracts\ChartRenderer;
use Psr\Log\NullLogger;

it('draws a transparent picture at twice the shown width', function (): void {
   $png = (new GdChartRenderer(new NullLogger))->render(['07', '08'], [3, 1], '#DC2626');
   $image = imagecreatefromstring($png);

   expect(imagesx($image))->toBe(ChartRenderer::WIDTH * 2)
      ->and(imagecolorsforindex($image, imagecolorat($image, imagesx($image) - 1, 0))['alpha'])->toBe(127);
});

it('draws nothing when there is nothing to count', function (array $values): void {
   expect((new GdChartRenderer(new NullLogger))->render(['07', '08'], $values, '#DC2626'))->toBeNull();
})->with([
   'no buckets' => [[]],
   'only zeros' => [[0, 0]],
]);
