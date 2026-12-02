<?php

namespace Database\Seeders;

use Illuminate\Support\Str;

trait DrawsSeedImages
{
    /**
     * A JPEG, the one type the images field accepts: a gradient in the category's colour with the
     * product's initials. GD's own encoder at a fixed quality, so a run writes the same bytes. The shop and the blog seed their covers with it.
     */
    private function drawImage(string $name, string $color, int $n): string
    {
        $initials = Str::upper(implode('', array_map(fn (string $word): string => mb_substr($word, 0, 1), array_slice(explode(' ', $name), 0, 2))));
        $channels = array_map(fn (string $pair): int => (int) hexdec($pair), str_split(substr($color, 1), 2));
        $image = imagecreatetruecolor(400, 400);

        // From the colour at one edge to the colour over slate at the other, turning per image.
        foreach (range(0, 399) as $line) {
            $mix = ($n % 2 === 0 ? $line : 400 - $line) / 400 * 0.65;
            [$red, $green, $blue] = array_map(fn (int $channel, int $slate): int => max(0, min(255, (int) round($channel + ($slate - $channel) * $mix))), $channels, [15, 23, 42]);
            $shade = $this->colour($image, $red, $green, $blue);
            $n < 2 ? imageline($image, 0, $line, 400, $line, $shade) : imageline($image, $line, 0, $line, 400, $shade);
        }

        // GD's built in font, drawn small and scaled up: no font file to ship.
        $glyphs = imagecreatetruecolor(max(1, imagefontwidth(5) * strlen($initials)), max(1, imagefontheight(5)));
        imagecolortransparent($glyphs, $this->colour($glyphs, 0, 0, 0));
        imagestring($glyphs, 5, 0, 0, $initials, $this->colour($glyphs, 255, 255, 255));
        $width = 100 * strlen($initials);
        imagecopyresized($image, $glyphs, intdiv(400 - $width, 2), 120, 0, 0, $width, 160, imagesx($glyphs), imagesy($glyphs));

        ob_start();
        imagejpeg($image, null, 85);

        return (string) ob_get_clean();
    }

    /**
     * @param  int<0, 255>  $red
     * @param  int<0, 255>  $green
     * @param  int<0, 255>  $blue
     */
    private function colour(\GdImage $image, int $red, int $green, int $blue): int
    {
        $colour = imagecolorallocate($image, $red, $green, $blue);

        // Black is 0 on a true colour image, so only false is the failure.
        return $colour === false ? throw new \RuntimeException('GD could not allocate a colour.') : $colour;
    }
}
