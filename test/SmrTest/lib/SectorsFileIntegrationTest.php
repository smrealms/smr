<?php declare(strict_types=1);

namespace SmrTest\lib;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use Smr\Galaxy;
use Smr\Game;
use Smr\Location;
use Smr\Pages\Admin\UniGen\UploadSmrFileProcessor;
use Smr\Planet;
use Smr\Port;
use Smr\Sector;
use Smr\SectorsFile;
use Smr\TransactionType;
use SmrTest\BaseIntegrationSpec;

#[CoversClass(SectorsFile::class)]
#[CoversClass(UploadSmrFileProcessor::class)]
class SectorsFileIntegrationTest extends BaseIntegrationSpec {

	#[Before]
	#[After]
	protected function clearUniverseCaches(): void {
		Game::clearCache();
		Galaxy::clearCache();
		Sector::clearCache();
		Planet::clearCache();
		Port::clearCache();
		Location::clearCache();
	}

	/**
	 * Create a game 41 map, export it, and import it to game 42.
	 * Test that the imported map is the same as the exported map.
	 */
	public function test_SectorsFile_export_import_idempotency(): void {
		$source = 41;
		$destination = 42;
		foreach ([$source => 'Original', $destination => 'Imported'] as $gameID => $name) {
			$game = Game::createGame($gameID);
			$game->setName($name);
			$game->setGameTypeID(Game::GAME_TYPE_DEFAULT);
			$game->setGameSpeed(1.0);
			$game->setStartTime(0);
		}
		foreach ([1, 2] as $galID) {
			$galaxy = Galaxy::createGalaxy($source, $galID);
			$galaxy->setName('Galaxy ' . $galID);
			$galaxy->setWidth(3);
			$galaxy->setHeight(4);
			$galaxy->setGalaxyType(Galaxy::TYPE_NEUTRAL);
			$galaxy->setMaxForceTime(3600);
		}
		Galaxy::saveGalaxies();
		foreach (Galaxy::getGameGalaxies($source, true) as $galaxy) {
			$galaxy->generateSectors();
			$galaxy->setConnectivity(75);
		}
		$sector = Sector::getSector($source, 1);
		$sector->setWarp(Sector::getSector($source, 13));
		$sector->addLocation(Location::getLocation($source, LOCATION_UNO));
		$sector->createPlanet();
		$port = $sector->createPort();
		$port->setLevel(2);
		$port->setRaceID(RACE_NEUTRAL);
		$port->addPortGood(GOODS_ORE, TransactionType::Buy);
		$port->addPortGood(GOODS_FOOD, TransactionType::Sell);
		Sector::saveSectors();
		Port::savePorts();

		// Get the .smr file map contents for the source game
		$file = SectorsFile::prepareContents(gameID: $source, player: null);

		// Import the .smr file map contents into the destination game
		new UploadSmrFileProcessor($destination)->import($file);

		// Now clear the cache and get the .smr file map contents for the destination game.
		// This will help validate that the import saved everything to the database properly.
		Galaxy::clearCache();
		Sector::clearCache();
		Planet::clearCache();
		Port::clearCache();
		$copy = SectorsFile::prepareContents(gameID: $destination, player: null);

		// Make sure the source and destination .smr file map contents are equivalent.
		$expectedSectorFile = self::mapSections($file);
		$copySectorFile = self::mapSections($copy);
		self::assertSame($expectedSectorFile, $copySectorFile);

		// Two 3x4 galaxies end at sector 24. Validate a non-empty .smr file.
		self::assertArrayHasKey('Sector=24', $expectedSectorFile);
	}

	/**
	 * @return array<array-key, mixed>
	 */
	private static function mapSections(string $file): array {
		// Compare the map only. The header includes a timestamp and each game has its own name.
		$map = strstr($file, '[Galaxies]');
		self::assertIsString($map);
		$sections = parse_ini_string($map, true, INI_SCANNER_RAW);
		self::assertIsArray($sections);
		// Section and field order can change on re-export. Sorting by key preserves IDs and values.
		foreach ($sections as $name => $fields) {
			self::assertIsArray($fields);
			ksort($fields);
			$sections[$name] = $fields;
		}
		ksort($sections);
		return $sections;
	}

}
