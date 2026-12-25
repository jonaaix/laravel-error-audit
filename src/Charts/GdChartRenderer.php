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

   private const PLOT_HEIGHT = 64;

   private const LABEL_HEIGHT = 20;

   private const FONT_PIXELS = 11;

   private const BAR_GAP = 3;

   private const BAR_RADIUS = 2;

   private const MAX_LABELS = 5;

   // Sits on a transparent canvas, so it has to stay legible on a white and on a dark card.
   private const LABEL_COLOUR = '#7B8494';

   private const BASELINE_COLOUR = '#9CA3AF';

   public function __construct(
      private readonly LoggerInterface $logger,
      private readonly ?string $fontPath = null,
   ) {}

   public function render(array $labels, array $values, string $colour): ?string
   {
      if ($values === [] || max($values) <= 0 || ! extension_loaded('gd')) {
         return null;
      }

      try {
         return $this->draw($labels, $values, $colour);
      } catch (Throwable $exception) {
         $this->logger->warning('Error audit: chart rendering failed.', [
            'exception' => $exception->getMessage(),
         ]);

         return null;
      }
   }

   /**
    * @param  list<string>  $labels
    * @param  list<int>  $values
    */
   private function draw(array $labels, array $values, string $colour): string
   {
      $canvas = $this->canvas();

      $this->drawBars($canvas, $values, $this->colour($canvas, $colour));
      $this->drawLabels($canvas, $labels);

      ob_start();
      imagepng($canvas, null, 9);

      return (string) ob_get_clean();
   }

   private function canvas(): GdImage
   {
      $canvas = imagecreatetruecolor(self::WIDTH * self::SCALE, (self::PLOT_HEIGHT + self::LABEL_HEIGHT) * self::SCALE);

      imagesavealpha($canvas, true);
      imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 255, 255, 255, 127));

      return $canvas;
   }

   /**
    * @param  list<int>  $values
    */
   private function drawBars(GdImage $canvas, array $values, int $colour): void
   {
      $slot = $this->slotWidth(count($values));
      $width = max(self::SCALE, (int) floor($slot) - self::BAR_GAP * self::SCALE);
      $bottom = self::PLOT_HEIGHT * self::SCALE;
      $maximum = max($values);

      imagefilledrectangle($canvas, 0, $bottom, self::WIDTH * self::SCALE, $bottom + 1, $this->colour($canvas, self::BASELINE_COLOUR));

      foreach ($values as $index => $value) {
         if ($value <= 0) {
            continue;
         }

         $height = max(self::BAR_RADIUS * 2 * self::SCALE, (int) round($bottom * $value / $maximum));
         $left = (int) round($slot * ($index + 0.5) - $width / 2);

         $this->drawBar($canvas, $left, $bottom - $height, $left + $width - 1, $bottom - 1, $colour);
      }
   }

   private function drawBar(GdImage $canvas, int $left, int $top, int $right, int $bottom, int $colour): void
   {
      $radius = min(self::BAR_RADIUS * self::SCALE, intdiv($right - $left, 2));

      imagefilledrectangle($canvas, $left, $top + $radius, $right, $bottom, $colour);
      imagefilledrectangle($canvas, $left + $radius, $top, $right - $radius, $top + $radius, $colour);
      imagefilledellipse($canvas, $left + $radius, $top + $radius, $radius * 2, $radius * 2, $colour);
      imagefilledellipse($canvas, $right - $radius, $top + $radius, $radius * 2, $radius * 2, $colour);
   }

   /**
    * @param  list<string>  $labels
    */
   private function drawLabels(GdImage $canvas, array $labels): void
   {
      $font = $this->fontPath ?? __DIR__.'/../../resources/fonts/open_sans.ttf';

      if (! is_file($font) || ! function_exists('imagettftext')) {
         return;
      }

      $size = self::FONT_PIXELS * self::SCALE * 0.75;
      $slot = $this->slotWidth(count($labels));
      $step = max(1, (int) ceil(count($labels) / self::MAX_LABELS));
      $baseline = (self::PLOT_HEIGHT + self::LABEL_HEIGHT - 4) * self::SCALE;
      $colour = $this->colour($canvas, self::LABEL_COLOUR);

      foreach ($labels as $index => $label) {
         if ($index % $step !== 0) {
            continue;
         }

         $box = imagettfbbox($size, 0, $font, $label);
         $width = abs($box[2] - $box[0]);
         $left = (int) round($slot * ($index + 0.5) - $width / 2);
         $left = max(0, min($left, self::WIDTH * self::SCALE - $width - 1));

         imagettftext($canvas, $size, 0, $left, $baseline, $colour, $font, $label);
      }
   }

   private function slotWidth(int $slots): float
   {
      return self::WIDTH * self::SCALE / $slots;
   }

   private function colour(GdImage $canvas, string $hex): int
   {
      [$red, $green, $blue] = sscanf($hex, '#%2x%2x%2x');

      return imagecolorallocate($canvas, $red, $green, $blue);
   }
}
