<?php

namespace MemberAwards\Util;

/**
 * Prepares an uploaded award image: trims transparent margins and scales it to fit a square,
 * keeping transparency. Uses GD directly; if GD can't read the file, the original is kept as-is.
 */
class IconImage
{
	const MAX_SIZE = 128;

	/**
	 * @return string|null path of a processed PNG temp file, or null to use the original upload
	 */
	public static function process($sourceFile)
	{
		if (!function_exists('imagecreatefromstring'))
		{
			return null;
		}

		$data = @file_get_contents($sourceFile);
		if ($data === false)
		{
			return null;
		}

		$src = @imagecreatefromstring($data);
		if (!$src)
		{
			return null;
		}

		if (!imageistruecolor($src))
		{
			imagepalettetotruecolor($src);
		}
		imagealphablending($src, false);
		imagesavealpha($src, true);

		$width = imagesx($src);
		$height = imagesy($src);

		// Trim fully transparent borders (alpha 127 in GD means fully transparent).
		$step = max(1, intval(max($width, $height) / 600));
		$minX = $width;
		$minY = $height;
		$maxX = -1;
		$maxY = -1;
		for ($y = 0; $y < $height; $y += $step)
		{
			for ($x = 0; $x < $width; $x += $step)
			{
				$alpha = (imagecolorat($src, $x, $y) >> 24) & 0x7F;
				if ($alpha < 120)
				{
					if ($x < $minX) { $minX = $x; }
					if ($x > $maxX) { $maxX = $x; }
					if ($y < $minY) { $minY = $y; }
					if ($y > $maxY) { $maxY = $y; }
				}
			}
		}

		if ($maxX < 0)
		{
			// Entirely transparent or no alpha information found: keep the full image.
			$minX = 0;
			$minY = 0;
			$maxX = $width - 1;
			$maxY = $height - 1;
		}
		else
		{
			$minX = max(0, $minX - $step);
			$minY = max(0, $minY - $step);
			$maxX = min($width - 1, $maxX + $step);
			$maxY = min($height - 1, $maxY + $step);
		}

		$cropW = $maxX - $minX + 1;
		$cropH = $maxY - $minY + 1;

		$scale = min(1, self::MAX_SIZE / max($cropW, $cropH));
		$newW = max(1, intval(round($cropW * $scale)));
		$newH = max(1, intval(round($cropH * $scale)));

		$dst = imagecreatetruecolor($newW, $newH);
		imagealphablending($dst, false);
		imagesavealpha($dst, true);
		imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
		imagecopyresampled($dst, $src, 0, 0, $minX, $minY, $newW, $newH, $cropW, $cropH);

		$tempFile = \XF\Util\File::getTempFile();
		$ok = imagepng($dst, $tempFile, 9);

		imagedestroy($src);
		imagedestroy($dst);

		return $ok ? $tempFile : null;
	}
}
