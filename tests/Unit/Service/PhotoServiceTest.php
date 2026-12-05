<?php

declare(strict_types=1);

namespace OCA\FamStock\Tests\Unit\Service;

use OCA\FamStock\Service\PhotoService;
use OCA\FamStock\Service\ValidationException;
use OCA\FamStock\Tests\Unit\Helpers;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use PHPUnit\Framework\TestCase;

class PhotoServiceTest extends TestCase {
	use Helpers;

	private static function png(int $w, int $h): string {
		$img = imagecreatetruecolor($w, $h);
		imagesavealpha($img, true);
		imagefill($img, 0, 0, (int)imagecolorallocatealpha($img, 0, 0, 0, 127));
		ob_start();
		imagepng($img);
		return (string)ob_get_clean();
	}

	public function testToJpegScalesDownKeepingRatio(): void {
		$jpeg = PhotoService::toJpeg(self::png(3200, 1600), 1600, 85);
		$info = getimagesizefromstring($jpeg);
		$this->assertSame([1600, 800], [$info[0], $info[1]]);
		$this->assertSame('image/jpeg', $info['mime']);
	}

	public function testToJpegNeverUpscales(): void {
		$info = getimagesizefromstring(PhotoService::toJpeg(self::png(300, 200), 1600, 85));
		$this->assertSame([300, 200], [$info[0], $info[1]]);
	}

	public function testTransparencyBecomesWhite(): void {
		$img = imagecreatefromstring(PhotoService::toJpeg(self::png(10, 10), 100, 95));
		$rgb = imagecolorsforindex($img, imagecolorat($img, 5, 5));
		$this->assertGreaterThan(245, $rgb['red']);
		$this->assertGreaterThan(245, $rgb['green']);
		$this->assertGreaterThan(245, $rgb['blue']);
	}

	public function testRejectsNonImage(): void {
		$this->expectException(ValidationException::class);
		PhotoService::toJpeg('definitely not an image', 100, 80);
	}

	public function testStoreWritesFullAndThumbnail(): void {
		$written = [];
		$folder = $this->createMock(ISimpleFolder::class);
		$folder->method('getFile')->willThrowException(new NotFoundException());
		$folder->method('newFile')->willReturnCallback(function (string $name) use (&$written) {
			$file = $this->createMock(ISimpleFile::class);
			$file->method('putContent')->willReturnCallback(function ($data) use ($name, &$written) {
				$written[$name] = getimagesizefromstring($data)[0];
			});
			return $file;
		});
		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->willReturn($folder);

		(new PhotoService($appData, $this->l10n()))->store(12, self::png(2000, 1000));

		$this->assertSame(['item-12.jpg' => 1600, 'item-12-thumb.jpg' => 400], $written);
	}

	public function testStoreRejectsNonImageWithTranslatedMessage(): void {
		try {
			(new PhotoService($this->createMock(IAppData::class), $this->l10n()))->store(1, 'not a picture');
			$this->fail('ValidationException expected');
		} catch (ValidationException $e) {
			$this->assertStringContainsString('Unsupported picture format', $e->getErrors()['photo']);
		}
	}

	public function testStoreRejectsEmptyData(): void {
		$this->expectException(ValidationException::class);
		(new PhotoService($this->createMock(IAppData::class), $this->l10n()))->store(1, '');
	}
}
