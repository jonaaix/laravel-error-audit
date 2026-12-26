<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Charts;

use Aaix\LaravelErrorAudit\Contracts\ChartRenderer;
use GdImage;
use Psr\Log\LoggerInterface;
use Throwable;

class GdChartRenderer implements ChartRenderer
{
   private const SCALE = 2;

   private const HEIGHT = 156;

   private const PLOT_TOP = 24;

   private const PLOT_BOTTOM = 136;

   private const TITLE_BASELINE = 9;

   private const LABEL_BASELINE = 152;

   private const FONT_PIXELS = 10;

   private const AXIS_GAP = 8;

   private const LABEL_GAP = 6;

   // Share of each time slot the bars fill; the rest is the gap between slots.
   private const SLOT_FILL = 0.75;

   private const MAX_BAR_WIDTH = 14;

   private const BAR_RADIUS = 2;

   private const MIN_BAR_HEIGHT = 2;

   private const ERROR_SHADES = ['#C10007', '#E7000B', '#FB2C36', '#FF6467', '#FFA2A2'];

   private const WARNING_SHADES = ['#E17100', '#FE9A00', '#FFB900', '#FFD230', '#FEE685'];

   // The canvas is transparent, so every text and line has to stay legible on a white and on a dark mail.
   private const ERROR_TEXT_COLOUR = '#EE2A33';

   private const WARNING_TEXT_COLOUR = '#C96400';

   private const LABEL_COLOUR = '#7B8494';

   private const GRID_ALPHA = 110;

   private const BASELINE_ALPHA = 64;

   public function __construct(
      private readonly LoggerInterface $logger,
      private readonly ?string $fontPath = null,
   ) {}

   public function render(array $labels, array $errors, array $warnings): ?string
   {
      if (max($this->tallest($errors), $this->tallest($warnings)) === 0 || ! extension_loaded('gd')) {
         return null;
      }

      try {
         return $this->draw($labels, $errors, $warnings);
      } catch (Throwable $exception) {
         $this->logger->warning('Error audit: chart rendering failed.', [
            'exception' => $exception->getMessage(),
         ]);

         return null;
      }
   }

   /**
    * @param  list<string>  $labels
    * @param  list<list<int>>  $errors
    * @param  list<list<int>>  $warnings
    */
   private function draw(array $labels, array $errors, array $warnings): string
   {
      $canvas = $this->canvas();
      $errorScale = $this->scaleFor($errors);
      $warningScale = $this->scaleFor($warnings);
      $left = $this->axisWidth($errorScale);
      $right = self::WIDTH * self::SCALE - $this->axisWidth($warningScale);

      $this->drawGrid($canvas, $left, $right);
      $this->drawErrorAxis($canvas, $errorScale, $left);
      $this->drawWarningAxis($canvas, $warningScale, $right);
      $this->drawLabels($canvas, $labels, $left, $right);
      $this->drawBars($canvas, count($labels), $left, $right, array_values(array_filter([
         $errorScale === null ? null : [$errors, $errorScale, self::ERROR_SHADES],
         $warningScale === null ? null : [$warnings, $warningScale, self::WARNING_SHADES],
      ])));

      ob_start();
      imagepng($canvas, null, 9);

      return (string) ob_get_clean();
   }

   private function canvas(): GdImage
   {
      $canvas = imagecreatetruecolor(self::WIDTH * self::SCALE, self::HEIGHT * self::SCALE);

      imagesavealpha($canvas, true);
      imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 255, 255, 255, 127));

      return $canvas;
   }

   /**
    * @param  list<list<int>>  $series
    */
   private function scaleFor(array $series): ?AxisScale
   {
      $tallest = $this->tallest($series);

      return $tallest === 0 ? null : AxisScale::for($tallest);
   }

   /**
    * @param  list<list<int>>  $series
    */
   private function tallest(array $series): int
   {
      return max([0, ...array_map(
         fn (int $bucket): int => array_sum(array_column($series, $bucket)),
         array_keys($series[0] ?? []),
      )]);
   }

   private function axisWidth(?AxisScale $scale): int
   {
      return $scale === null ? 0 : $this->textWidth($scale->label(AxisScale::STEPS)) + self::AXIS_GAP * self::SCALE;
   }

   private function drawGrid(GdImage $canvas, int $left, int $right): void
   {
      foreach (range(0, AxisScale::STEPS) as $step) {
         $y = $this->stepPosition($step);
         $colour = $this->colour($canvas, self::LABEL_COLOUR, $step === 0 ? self::BASELINE_ALPHA : self::GRID_ALPHA);

         imagefilledrectangle($canvas, $left, $y, $right - 1, $y + self::SCALE - 1, $colour);
      }
   }

   private function drawErrorAxis(GdImage $canvas, ?AxisScale $scale, int $left): void
   {
      if ($scale === null) {
         return;
      }

      $this->text($canvas, __('ERRORS'), 0, self::TITLE_BASELINE * self::SCALE, self::ERROR_TEXT_COLOUR);

      foreach (range(0, AxisScale::STEPS) as $step) {
         $label = $scale->label($step);
         $x = $left - self::AXIS_GAP * self::SCALE - $this->textWidth($label);

         $this->text($canvas, $label, $x, $this->stepPosition($step) + 4 * self::SCALE, self::ERROR_TEXT_COLOUR);
      }
   }

   private function drawWarningAxis(GdImage $canvas, ?AxisScale $scale, int $right): void
   {
      if ($scale === null) {
         return;
      }

      $title = __('WARNINGS');
      $titleLeft = self::WIDTH * self::SCALE - $this->textWidth($title) - self::SCALE;

      $this->text($canvas, $title, $titleLeft, self::TITLE_BASELINE * self::SCALE, self::WARNING_TEXT_COLOUR);

      foreach (range(0, AxisScale::STEPS) as $step) {
         $this->text($canvas, $scale->label($step), $right + self::AXIS_GAP * self::SCALE, $this->stepPosition($step) + 4 * self::SCALE, self::WARNING_TEXT_COLOUR);
      }
   }

   /**
    * @param  list<string>  $labels
    */
   private function drawLabels(GdImage $canvas, array $labels, int $left, int $right): void
   {
      $slot = ($right - $left) / count($labels);
      $widest = max(array_map($this->textWidth(...), $labels));
      $every = max(1, (int) ceil(($widest + self::LABEL_GAP * self::SCALE) / $slot));

      foreach ($labels as $index => $label) {
         if ($index % $every !== 0) {
            continue;
         }

         $x = (int) round($left + $slot * ($index + 0.5) - $this->textWidth($label) / 2);

         $this->text($canvas, $label, max(0, $x), self::LABEL_BASELINE * self::SCALE, self::LABEL_COLOUR);
      }
   }

   /**
    * @param  list<array{0: list<list<int>>, 1: AxisScale, 2: list<string>}>  $stacks
    */
   private function drawBars(GdImage $canvas, int $buckets, int $left, int $right, array $stacks): void
   {
      $slot = ($right - $left) / $buckets;
      $width = max(self::SCALE, min(self::MAX_BAR_WIDTH * self::SCALE, (int) floor($slot * self::SLOT_FILL / count($stacks))));

      foreach (range(0, $buckets - 1) as $bucket) {
         $x = (int) round($left + $slot * ($bucket + 0.5) - $width * count($stacks) / 2);

         foreach ($stacks as [$series, $scale, $shades]) {
            $this->drawStack($canvas, array_column($series, $bucket), $scale, $shades, $x, $width - 1);
            $x += $width;
         }
      }
   }

   /**
    * @param  list<int>  $counts
    * @param  list<string>  $shades
    */
   private function drawStack(GdImage $canvas, array $counts, AxisScale $scale, array $shades, int $left, int $width): void
   {
      $total = array_sum($counts);

      if ($total === 0) {
         return;
      }

      $bottom = self::PLOT_BOTTOM * self::SCALE;
      $height = max(
         self::MIN_BAR_HEIGHT * self::SCALE,
         (int) round((self::PLOT_BOTTOM - self::PLOT_TOP) * self::SCALE * $total / $scale->ceiling()),
      );
      $below = 0;

      foreach ($counts as $index => $count) {
         if ($count === 0) {
            continue;
         }

         $segmentBottom = $bottom - (int) round($height * $below / $total);
         $below += $count;
         $segmentTop = $bottom - (int) round($height * $below / $total);

         if ($segmentTop < $segmentBottom) {
            $colour = $this->colour($canvas, $shades[min($index, count($shades) - 1)]);

            $this->drawSegment($canvas, $left, $segmentTop, $left + $width - 1, $segmentBottom - 1, $colour, $below === $total);
         }
      }
   }

   private function drawSegment(GdImage $canvas, int $left, int $top, int $right, int $bottom, int $colour, bool $rounded): void
   {
      $radius = $rounded ? min(self::BAR_RADIUS * self::SCALE, intdiv($right - $left, 2), intdiv($bottom - $top, 2)) : 0;

      if ($radius < 1) {
         imagefilledrectangle($canvas, $left, $top, $right, $bottom, $colour);

         return;
      }

      imagefilledrectangle($canvas, $left, $top + $radius, $right, $bottom, $colour);
      imagefilledrectangle($canvas, $left + $radius, $top, $right - $radius, $top + $radius, $colour);
      imagefilledellipse($canvas, $left + $radius, $top + $radius, $radius * 2, $radius * 2, $colour);
      imagefilledellipse($canvas, $right - $radius, $top + $radius, $radius * 2, $radius * 2, $colour);
   }

   private function stepPosition(int $step): int
   {
      $height = self::PLOT_BOTTOM - self::PLOT_TOP;

      return (int) round((self::PLOT_BOTTOM - $height * $step / AxisScale::STEPS) * self::SCALE);
   }

   private function text(GdImage $canvas, string $text, int $x, int $y, string $colour): void
   {
      $font = $this->font();

      if ($font !== null) {
         imagettftext($canvas, $this->fontSize(), 0, $x, $y, $this->colour($canvas, $colour), $font, $text);
      }
   }

   private function textWidth(string $text): int
   {
      $font = $this->font();

      if ($font === null) {
         return 0;
      }

      $box = imagettfbbox($this->fontSize(), 0, $font, $text);

      return (int) abs($box[2] - $box[0]);
   }

   private function font(): ?string
   {
      $path = $this->fontPath ?? __DIR__.'/../../resources/fonts/open_sans.ttf';

      return is_file($path) && function_exists('imagettftext') ? $path : null;
   }

   private function fontSize(): float
   {
      return self::FONT_PIXELS * self::SCALE * 0.75;
   }

   private function colour(GdImage $canvas, string $hex, int $alpha = 0): int
   {
      [$red, $green, $blue] = sscanf($hex, '#%2x%2x%2x');

      return imagecolorallocatealpha($canvas, $red, $green, $blue, $alpha);
   }
}
