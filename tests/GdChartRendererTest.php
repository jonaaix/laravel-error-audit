<?php

declare(strict_types=1);

use Aaix\LaravelErrorAudit\Charts\AxisScale;
use Aaix\LaravelErrorAudit\Charts\GdChartRenderer;
use Aaix\LaravelErrorAudit\Contracts\ChartRenderer;
use Psr\Log\AbstractLogger;

/**
 * @param  list<string>  $labels
 * @param  list<list<int>>  $errors
 * @param  list<list<int>>  $warnings
 */
function chart(array $labels, array $errors, array $warnings): ?string
{
   return (new GdChartRenderer(new class extends AbstractLogger
   {
      public function log($level, string|Stringable $message, array $context = []): void
      {
         throw new RuntimeException($message.' '.implode(' ', $context));
      }
   }))->render($labels, $errors, $warnings);
}

/**
 * @return array<string, true>
 */
function chartColours(string $png): array
{
   $image = imagecreatefromstring($png);
   $colours = [];

   for ($x = 0; $x < imagesx($image); $x += 2) {
      for ($y = 0; $y < imagesy($image); $y += 2) {
         $pixel = imagecolorat($image, $x, $y);

         if ($pixel >> 24 === 0) {
            $colours[sprintf('#%06X', $pixel)] = true;
         }
      }
   }

   return $colours;
}

it('draws a transparent picture at twice the shown width', function (): void {
   $image = imagecreatefromstring(chart(['07', '08'], [[3, 1]], [[0, 2]]));

   expect(imagesx($image))->toBe(ChartRenderer::WIDTH * 2)
      ->and(imagecolorsforindex($image, imagecolorat($image, imagesx($image) / 2, 0))['alpha'])->toBe(127);
});

it('draws nothing when there is nothing to count', function (array $errors, array $warnings): void {
   expect(chart(['07', '08'], $errors, $warnings))->toBeNull();
})->with([
   'no issues' => [[], []],
   'only zeros' => [[[0, 0]], [[0, 0]]],
]);

it('stacks one shade per series and shows both levels', function (): void {
   expect(chartColours(chart(['07', '08'], [[3, 1], [2, 0]], [[0, 4]])))
      ->toHaveKeys(['#C10007', '#E7000B', '#E17100'])
      ->not->toHaveKey('#FE9A00');
});

it('leaves out the axis of a level nothing was logged on', function (array $errors, array $warnings, string $shown, string $hidden): void {
   expect(chartColours(chart(['07', '08'], $errors, $warnings)))->toHaveKey($shown)->not->toHaveKey($hidden);
})->with([
   'errors only' => [[[3, 1]], [], '#EE2A33', '#C96400'],
   'warnings only' => [[], [[3, 1]], '#C96400', '#EE2A33'],
]);

it('keeps a single error visible beside thousands', function (): void {
   $image = imagecreatefromstring(chart(['07', '08'], [[9000, 1]], []));
   $column = (int) (imagesx($image) * 0.76);
   $drawn = array_filter(range(0, imagesy($image) - 1), fn (int $y): bool => imagecolorat($image, $column, $y) === 0xC10007);

   expect($drawn)->not->toBeEmpty();
});

it('numbers the axis in whole and distinct steps', function (int $maximum, array $labels): void {
   $scale = AxisScale::for($maximum);

   expect(array_map($scale->label(...), range(0, AxisScale::STEPS)))->toBe($labels)
      ->and($scale->ceiling())->toBeGreaterThanOrEqual($maximum);
})->with([
   [1, ['0', '1', '2', '3', '4']],
   [5, ['0', '2', '4', '6', '8']],
   [16, ['0', '4', '8', '12', '16']],
   [53, ['0', '15', '30', '45', '60']],
   [7400, ['0', '2,000', '4,000', '6,000', '8,000']],
]);
