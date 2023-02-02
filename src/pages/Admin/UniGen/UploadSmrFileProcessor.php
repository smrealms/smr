<?php declare(strict_types=1);

namespace Smr\Pages\Admin\UniGen;

use Exception;
use Override;
use Smr\Account;
use Smr\Galaxy;
use Smr\Location;
use Smr\Page\AccountPageProcessor;
use Smr\PlanetTypes\PlanetTypeID;
use Smr\Port;
use Smr\Request;
use Smr\Sector;
use Smr\TransactionType;
use Smr\TypeHelpers\Type;

class UploadSmrFileProcessor extends AccountPageProcessor {

	public function __construct(
		private readonly int $gameID,
	) {}

	#[Override]
	public function build(Account $account): never {
		if (Request::getUploadError('smr_file') !== UPLOAD_ERR_OK) {
			create_error('Failed to upload SMR file!');
		}

		$ini_str = file_get_contents(Request::getUploadedTmpName('smr_file'));
		if ($ini_str === false) {
			throw new Exception('Failed to read temporary file');
		}

		$this->import($ini_str);
		new EditGalaxy(canEdit: true, gameID: $this->gameID)->go();
	}

	public function import(string $ini_str): void {
		// We only care about the sections after [Metadata], and the earlier
		// sections have invalid INI key characters (e.g. Creonti "Big Daddy", Salvene
		// Supply & Plunder). For this reason, we simply remove the offending sections
		// instead of trying to encode all the special characters: ?{}|&~![()^"
		//
		// NOTE: these special characters are allowed in the ini-values, but only if
		// we use the "raw" scanner. We need this because of the "Location=" values.
		$ini_substr = strstr($ini_str, '[Metadata]');
		if ($ini_substr === false) {
			create_error('Could not find [Metadata] section in SMR file');
		}
		$data = $this->parseSmrFile($ini_substr);

		$version = $data['Metadata']['FileVersion'];
		if ($version !== SMR_FILE_VERSION) {
			create_error('Uploaded v' . $version . ' is incompatible with server expecting v' . SMR_FILE_VERSION);
		}

		// PHP parses exported galaxy IDs as integer keys.
		if (!Type::array(keyType: Type::int())->accepts($data['Galaxies'])) {
			throw new Exception('Invalid SMR galaxy IDs.');
		}
		foreach ($data['Galaxies'] as $galID => $details) {
			[$width, $height, $type, $name, $maxForceTime] = explode(',', $details);
			$galaxy = Galaxy::createGalaxy($this->gameID, $galID);
			$galaxy->setWidth(str2int($width));
			$galaxy->setHeight(str2int($height));
			$galaxy->setGalaxyType($type);
			$galaxy->setName($name);
			$galaxy->setMaxForceTime(str2int($maxForceTime));
		}
		// Workaround for Galaxy::getStartSector depending on all other galaxies
		Galaxy::saveGalaxies();
		foreach (Galaxy::getGameGalaxies($this->gameID, true) as $galaxy) {
			$galaxy->generateSectors();
		}

		// Populate the sectors
		foreach ($data as $key => $vals) {
			if (preg_match('/^Sector=(\d+)$/', $key, $matches) !== 1) {
				continue;
			}

			$sectorID = str2int($matches[1]);
			$editSector = Sector::getSector($this->gameID, $sectorID);

			// Sector connections (we assume link sectors are correct)
			foreach (Sector::getLinkDirs() as $dir) {
				if (isset($vals[$dir])) {
					$editSector->enableLink($dir);
				} else {
					$editSector->disableLink($dir);
				}
			}

			// Ports
			if (isset($vals['Port Level'])) {
				$port = $editSector->createPort();
				$port->setRaceID(str2int($vals['Port Race']));
				$port->setLevel(str2int($vals['Port Level']));
				$port->setCreditsToDefault();
				// SMR file indicates the port action Buys/Sells,
				// but Port::addPortGood uses the player action.
				if (isset($vals['Buys'])) {
					foreach (explode(',', $vals['Buys']) as $goodID) {
						$port->addPortGood(str2int($goodID), TransactionType::Sell);
					}
				}
				if (isset($vals['Sells'])) {
					foreach (explode(',', $vals['Sells']) as $goodID) {
						$port->addPortGood(str2int($goodID), TransactionType::Buy);
					}
				}
			}

			// Locations
			$allLocs = Location::getAllLocations($this->gameID);
			if (isset($vals['Locations'])) {
				$locNames = explode(',', $vals['Locations']);
				foreach ($locNames as $locName) {
					// Since we only know the location name, we must search for it
					$found = false;
					foreach ($allLocs as $loc) {
						if ($locName === inify($loc->getName())) {
							$editSector->addLocation($loc);
							$found = true;
							break;
						}
					}
					if (!$found) {
						create_error('Could not find location named: ' . $locName);
					}
				}
			}

			// Warps
			if (isset($vals['Warp'])) {
				$editSector->setWarp(Sector::getSector($this->gameID, str2int($vals['Warp'])));
			}

			// Planets
			if (isset($vals['Planet'])) {
				$planetTypeID = PlanetTypeID::from(str2int($vals['Planet']));
				$editSector->createPlanet($planetTypeID);
			}
		}

		// Save so that sector links and ports persist
		// (otherwise they are overwritten somewhere while forwarding)
		Sector::saveSectors();
		Port::savePorts();
	}

	/**
	 * Parses an SMR export into the section/value structure it requires.
	 *
	 * @return array<string, array<array-key, string>>
	 */
	private function parseSmrFile(string $contents): array {
		$data = parse_ini_string($contents, true, INI_SCANNER_RAW);
		if ($data === false) {
			throw new Exception('Failed to parse SMR file. Please check the file for errors.');
		}

		$sectionType = Type::array(valueType: Type::string());
		$type = Type::array(valueType: $sectionType, keyType: Type::string());
		if (!$type->accepts($data)) {
			throw new Exception('Invalid SMR file sections.');
		}

		return $data;
	}

}
