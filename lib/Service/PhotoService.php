<?php

declare(strict_types=1);

namespace OCA\FamStock\Service;

use OCP\Files\IAppData;
use OCP\Files\NotFoundException as FileNotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IL10N;

/**
 * Stores one photo per item in the app data folder (shared by every user),
 * as a normalised JPEG plus a small thumbnail for the grid view.
 */
class PhotoService {
	public const MAX_SIZE = 1600;
	public const THUMB_SIZE = 400;
	public const MAX_UPLOAD_BYTES = 25 * 1024 * 1024;
	public const SUPPORTED_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/bmp', 'image/x-ms-bmp', 'image/avif'];

	public function __construct(
		private IAppData $appData,
		private IL10N $l,
	) {
	}

	/** @throws ValidationException */
	public function store(int $itemId, string $imageData): void {
		if ($imageData === '' || strlen($imageData) > self::MAX_UPLOAD_BYTES) {
			throw new ValidationException(['photo' => $this->l->t('The picture is empty or too large (25 MB max).')]);
		}
		try {
			$full = self::toJpeg($imageData, self::MAX_SIZE, 85);
			$thumb = self::toJpeg($imageData, self::THUMB_SIZE, 80);
		} catch (ValidationException) {
			throw new ValidationException(['photo' => $this->l->t('Unsupported picture format (use JPEG, PNG or WebP).')]);
		}

		$folder = $this->folder();
		$this->put($folder, self::name($itemId, false), $full);
		$this->put($folder, self::name($itemId, true), $thumb);
	}

	/** @throws FileNotFoundException */
	public function get(int $itemId, bool $thumb): ISimpleFile {
		return $this->folder()->getFile(self::name($itemId, $thumb));
	}

	public function delete(int $itemId): void {
		$folder = $this->folder();
		foreach ([false, true] as $thumb) {
			try {
				$folder->getFile(self::name($itemId, $thumb))->delete();
			} catch (FileNotFoundException) {
			}
		}
	}

	/**
	 * Decodes any GD-supported image, applies the EXIF orientation,
	 * scales it down to fit $max x $max and re-encodes it as JPEG
	 * (transparent areas become white).
	 *
	 * @throws ValidationException
	 */
	public static function toJpeg(string $data, int $max, int $quality): string {
		// check the format first: imagecreatefromstring() logs a warning on unknown data
		$mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($data);
		$src = in_array($mime, self::SUPPORTED_MIME_TYPES, true) ? @imagecreatefromstring($data) : false;
		if ($src === false) {
			throw new ValidationException(['photo' => 'Unsupported picture format.']);
		}
		$src = self::orient($src, $data);

		$w = imagesx($src);
		$h = imagesy($src);
		$ratio = min(1.0, (float)$max / (float)max($w, $h));
		$nw = max(1, (int)round((float)$w * $ratio));
		$nh = max(1, (int)round((float)$h * $ratio));

		$dst = imagecreatetruecolor($nw, $nh);
		imagefill($dst, 0, 0, (int)imagecolorallocate($dst, 255, 255, 255));
		imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

		ob_start();
		imagejpeg($dst, null, $quality);
		return (string)ob_get_clean();
	}

	private static function orient(\GdImage $img, string $data): \GdImage {
		if (!function_exists('exif_read_data') || !str_starts_with($data, "\xFF\xD8")) {
			return $img;
		}
		$stream = fopen('php://memory', 'r+b');
		if ($stream === false) {
			return $img;
		}
		fwrite($stream, $data);
		rewind($stream);
		$exif = @exif_read_data($stream);
		fclose($stream);
		$orientation = is_array($exif) ? (int)($exif['Orientation'] ?? 1) : 1;

		$rotated = match ($orientation) {
			3, 4 => imagerotate($img, 180, 0),
			5, 6 => imagerotate($img, -90, 0),
			7, 8 => imagerotate($img, 90, 0),
			default => $img,
		};
		if ($rotated === false) {
			return $img;
		}
		if (in_array($orientation, [2, 4, 5, 7], true)) {
			imageflip($rotated, IMG_FLIP_HORIZONTAL);
		}
		return $rotated;
	}

	private static function name(int $itemId, bool $thumb): string {
		return 'item-' . $itemId . ($thumb ? '-thumb' : '') . '.jpg';
	}

	private function folder(): ISimpleFolder {
		try {
			return $this->appData->getFolder('photos');
		} catch (FileNotFoundException) {
			return $this->appData->newFolder('photos');
		}
	}

	private function put(ISimpleFolder $folder, string $name, string $content): void {
		try {
			$file = $folder->getFile($name);
		} catch (FileNotFoundException) {
			$file = $folder->newFile($name);
		}
		$file->putContent($content);
	}
}
