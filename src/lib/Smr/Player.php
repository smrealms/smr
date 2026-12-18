<?php declare(strict_types=1);

namespace Smr;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Exception;
use Smr\Exceptions\AccountNotFound;
use Smr\Exceptions\MissionNotPossible;
use Smr\Exceptions\PlayerNotFound;
use Smr\Exceptions\UserError;
use Smr\MissionActions\EnterSector;
use Smr\Pages\Account\HallOfFamePersonal;
use Smr\Pages\Player\ExamineFriendlyTrader;
use Smr\Pages\Player\ExamineTrader;
use Smr\Pages\Player\NewbieLeaveProcessor;
use Smr\Pages\Player\Planet\KickProcessor;
use Smr\Pages\Player\SearchForTraderResult;
use Smr\Pages\Player\WeaponDisplayToggleProcessor;
use Smr\Traits\RaceID;

/**
 * @phpstan-type TickerData array{Type: string, Time: int, Expires: int, Recent: string}
 */
class Player {

	use RaceID;

	protected const int TIME_FOR_FEDERAL_BOUNTY_ON_PR = 10800;
	protected const int TIME_FOR_ALLIANCE_SWITCH = 0;
	protected const int FIRST_RESERVED_PLAYER_ID = 65000;

	protected const float SHIP_INSURANCE_FRACTION = 0.25; // ship value regained on death

	protected const int HOF_CHANGED = 1;
	protected const int HOF_NEW = 2;

	/** @var array<int, array<int, array<int, self>>> */
	protected static array $CACHE_SECTOR_PLAYERS = [];
	/** @var array<int, array<int, array<int, self>>> */
	protected static array $CACHE_PLANET_PLAYERS = [];
	/** @var array<int, array<int, array<int, self>>> */
	protected static array $CACHE_ALLIANCE_PLAYERS = [];
	/** @var array<int, self> */
	protected static array $CACHE_PLAYERS = [];

	public const string SQL = 'player_id = :player_id';
	/** @var array{player_id: int} */
	public readonly array $SQLID;

	protected string $playerName;
	protected readonly int $accountID;
	protected readonly int $playerNumber;
	protected readonly int $gameID;
	protected int $sectorID;
	protected int $lastSectorID;
	protected int $newbieTurns;
	protected bool $dead;
	protected bool $npc = false; // initialized for legacy combat logs
	protected bool $newbieStatus;
	protected bool $newbieWarning;
	protected bool $landedOnPlanet;
	protected int $lastActive;
	protected int $credits;
	protected int $alignment;
	protected int $experience;
	protected ?PlayerLevel $level;
	protected int $allianceID;
	protected int $shipID;
	protected int $kills;
	protected int $deaths;
	protected int $assists;
	/** @var array<int, int> */
	protected array $personalRelations;
	/** @var array<int, int> */
	protected array $relations;
	protected int $militaryPayment;
	/** @var array<int, Bounty> */
	protected array $bounties;
	protected int $turns;
	protected int $lastCPLAction;

	/** @var array<string, TickerData> */
	protected array $tickers;
	protected int $lastTurnUpdate;
	protected int $lastNewsUpdate;
	protected int $allianceJoinable;
	protected int $lastPort;
	protected int $bank;
	protected int $zoom;
	protected bool $displayMissions;
	protected bool $displayWeapons;
	protected bool $forceDropMessages;
	protected ScoutMessageGroupType $scoutMessageGroupType;
	protected bool $ignoreGlobals;
	protected Path|false $plottedCourse;
	protected bool $nameChanged;
	protected bool $raceChanged;
	protected bool $combatDronesKamikazeOnMines;
	protected string|false $customShipName;
	/** @var array<int, StoredDestination> */
	protected array $storedDestinations;
	/** @var array<int, bool> */
	protected array $canFed;
	protected bool $underAttack;

	/** @var array<int> */
	protected array $unvisitedSectors;
	/** @var array<int, int> */
	protected array $allianceRoles = [
		0 => 0,
	];

	protected bool $draftLeader;
	protected string|false $gpWriter;
	/** @var array<string, float> */
	protected array $HOF;
	/** @var array<string, string> */
	protected static array $HOFVis;

	protected bool $hasChanged = false;
	/** @var array<string, int> */
	protected array $hasHOFChanged = [];
	/** @var array<string, true> */
	protected static array $hasHOFVisChanged = [];

	public static function clearCache(): void {
		self::$CACHE_PLAYERS = [];
		self::$CACHE_SECTOR_PLAYERS = [];
		self::$CACHE_PLANET_PLAYERS = [];
		self::$CACHE_ALLIANCE_PLAYERS = [];
	}

	public static function savePlayers(): void {
		foreach (self::$CACHE_PLAYERS as $player) {
			$player->save();
		}
	}

	/**
	 * @param array<int> $allianceIDs
	 * @return array<int, self>
	 */
	public static function getSectorPlayersByAlliances(int $gameID, int $sectorID, array $allianceIDs, bool $forceUpdate = false): array {
		$players = self::getSectorPlayers($gameID, $sectorID, $forceUpdate); // Don't use & as we do an unset
		foreach ($players as $playerID => $player) {
			if (!in_array($player->getAllianceID(), $allianceIDs, true)) {
				unset($players[$playerID]);
			}
		}
		return $players;
	}

	/**
	 * Returns the same players as getSectorPlayers (e.g. not on planets),
	 * but for an entire galaxy rather than a single sector. This is useful
	 * for reducing the number of queries in galaxy-wide processing.
	 *
	 * @return array<int, array<int, self>>
	 */
	public static function getGalaxyPlayers(int $gameID, int $galaxyID, bool $forceUpdate = false): array {
		$db = Database::getInstance();
		$dbResult = $db->read('SELECT player.* FROM player LEFT JOIN sector USING(game_id, sector_id) WHERE game_id = :game_id AND land_on_planet = :land_on_planet AND (last_cpl_action > :hidden_time OR newbie_turns = 0) AND galaxy_id = :galaxy_id', [
			'game_id' => $db->escapeNumber($gameID),
			'land_on_planet' => $db->escapeBoolean(false),
			'hidden_time' => $db->escapeNumber(Epoch::time() - TIME_BEFORE_HIDDEN),
			'galaxy_id' => $db->escapeNumber($galaxyID),
		]);
		$galaxyPlayers = [];
		foreach ($dbResult->records() as $dbRecord) {
			$sectorID = $dbRecord->getInt('sector_id');
			$playerID = $dbRecord->getInt('player_id');
			$player = self::getPlayer($playerID, $forceUpdate, $dbRecord);
			self::$CACHE_SECTOR_PLAYERS[$gameID][$sectorID][$playerID] = $player;
			$galaxyPlayers[$sectorID][$playerID] = $player;
		}
		return $galaxyPlayers;
	}

	/**
	 * @return array<int, self>
	 */
	public static function getSectorPlayers(int $gameID, int $sectorID, bool $forceUpdate = false): array {
		if ($forceUpdate || !isset(self::$CACHE_SECTOR_PLAYERS[$gameID][$sectorID])) {
			$db = Database::getInstance();
			$dbResult = $db->read(
				'SELECT * FROM player
				WHERE sector_id = :sector_id AND game_id = :game_id AND land_on_planet = :land_on_planet
					AND (last_cpl_action > :hidden_time OR newbie_turns = 0)
				ORDER BY last_cpl_action DESC, player_id ASC',
				[
					'sector_id' => $db->escapeNumber($sectorID),
					'game_id' => $db->escapeNumber($gameID),
					'land_on_planet' => $db->escapeBoolean(false),
					'hidden_time' => $db->escapeNumber(Epoch::time() - TIME_BEFORE_HIDDEN),
				],
			);
			$players = [];
			foreach ($dbResult->records() as $dbRecord) {
				$playerID = $dbRecord->getInt('player_id');
				$player = self::getPlayer($playerID, $forceUpdate, $dbRecord);
				if (!$player->isObserver()) {
					$players[$playerID] = $player;
				}
			}
			self::$CACHE_SECTOR_PLAYERS[$gameID][$sectorID] = $players;
		}
		return self::$CACHE_SECTOR_PLAYERS[$gameID][$sectorID];
	}

	/**
	 * @return array<int, self>
	 */
	public static function getPlanetPlayers(int $gameID, int $sectorID, bool $forceUpdate = false): array {
		if ($forceUpdate || !isset(self::$CACHE_PLANET_PLAYERS[$gameID][$sectorID])) {
			$db = Database::getInstance();
			$dbResult = $db->select(
				'player',
				[
					'sector_id' => $sectorID,
					'game_id' => $gameID,
					'land_on_planet' => $db->escapeBoolean(true),
				],
				orderBy: ['last_cpl_action'],
				order: ['DESC'],
			);
			$players = [];
			foreach ($dbResult->records() as $dbRecord) {
				$playerID = $dbRecord->getInt('player_id');
				$player = self::getPlayer($playerID, $forceUpdate, $dbRecord);
				if (!$player->isObserver()) {
					$players[$playerID] = $player;
				}
			}
			self::$CACHE_PLANET_PLAYERS[$gameID][$sectorID] = $players;
		}
		return self::$CACHE_PLANET_PLAYERS[$gameID][$sectorID];
	}

	/**
	 * @return array<int, self>
	 */
	public static function getAlliancePlayers(int $gameID, int $allianceID, bool $forceUpdate = false): array {
		if ($forceUpdate || !isset(self::$CACHE_ALLIANCE_PLAYERS[$gameID][$allianceID])) {
			$db = Database::getInstance();
			$dbResult = $db->select(
				'player',
				[
					'alliance_id' => $allianceID,
					'game_id' => $gameID,
				],
				orderBy: ['experience'],
				order: ['DESC'],
			);
			$players = [];
			foreach ($dbResult->records() as $dbRecord) {
				$playerID = $dbRecord->getInt('player_id');
				$players[$playerID] = self::getPlayer($playerID, $forceUpdate, $dbRecord);
			}
			self::$CACHE_ALLIANCE_PLAYERS[$gameID][$allianceID] = $players;
		}
		return self::$CACHE_ALLIANCE_PLAYERS[$gameID][$allianceID];
	}

	public static function getPlayerByAccountAndGame(int $accountID, int $gameID, bool $forceUpdate = false): self {
		$db = Database::getInstance();
		$dbResult = $db->select('player', [
			'account_id' => $accountID,
			'game_id' => $gameID,
		]);
		if ($dbResult->hasRecord()) {
			return self::getPlayerFromRecord($dbResult->record(), $forceUpdate);
		}
		throw new PlayerNotFound('Invalid accountID: ' . $accountID . ' OR gameID: ' . $gameID);
	}

	public static function getPlayerByPlayerNumber(int $playerNumber, int $gameID, bool $forceUpdate = false): self {
		$db = Database::getInstance();
		$dbResult = $db->select('player', [
			'game_id' => $gameID,
			'player_number' => $playerNumber,
		]);
		if ($dbResult->hasRecord()) {
			return self::getPlayerFromRecord($dbResult->record(), $forceUpdate);
		}
		throw new PlayerNotFound('Player number not found.');
	}

	public static function getPlayerByPlayerName(string $playerName, int $gameID, bool $forceUpdate = false): self {
		$db = Database::getInstance();
		$dbResult = $db->select('player', [
			'game_id' => $gameID,
			'player_name' => $playerName,
		]);
		if ($dbResult->hasRecord()) {
			return self::getPlayerFromRecord($dbResult->record(), $forceUpdate);
		}
		throw new PlayerNotFound('Player Name not found.');
	}

	private static function getPlayerFromRecord(DatabaseRecord $dbRecord, bool $forceUpdate): self {
		$playerID = $dbRecord->getInt('player_id');
		return self::getPlayer($playerID, $forceUpdate, $dbRecord);
	}

	public static function getPlayer(
		int $playerID,
		bool $forceUpdate = false,
		?DatabaseRecord $dbRecord = null,
	): self {
		if ($forceUpdate || !isset(self::$CACHE_PLAYERS[$playerID])) {
			self::$CACHE_PLAYERS[$playerID] = new self($playerID, $dbRecord);
		}
		return self::$CACHE_PLAYERS[$playerID];
	}

	protected function __construct(
		protected readonly int $playerID,
		?DatabaseRecord $dbRecord = null,
	) {
		$db = Database::getInstance();

		$this->SQLID = ['player_id' => $playerID];
		if ($dbRecord === null) {
			$dbResult = $db->select('player', $this->SQLID);
			if ($dbResult->hasRecord()) {
				$dbRecord = $dbResult->record();
			}
		}
		if ($dbRecord === null) {
			throw new PlayerNotFound('Invalid playerID: ' . $playerID);
		}
		$this->playerName = $dbRecord->getString('player_name');
		$this->accountID = $dbRecord->getInt('account_id');
		$this->playerNumber = $dbRecord->getInt('player_number');
		$this->gameID = $dbRecord->getInt('game_id');
		$this->sectorID = $dbRecord->getInt('sector_id');
		$this->lastSectorID = $dbRecord->getInt('last_sector_id');
		$this->turns = $dbRecord->getInt('turns');
		$this->lastTurnUpdate = $dbRecord->getInt('last_turn_update');
		$this->newbieTurns = $dbRecord->getInt('newbie_turns');
		$this->lastNewsUpdate = $dbRecord->getInt('last_news_update');
		$this->dead = $dbRecord->getBoolean('dead');
		$this->npc = $dbRecord->getBoolean('npc');
		$this->newbieStatus = $dbRecord->getBoolean('newbie_status');
		$this->landedOnPlanet = $dbRecord->getBoolean('land_on_planet');
		$this->lastActive = $dbRecord->getInt('last_active');
		$this->lastCPLAction = $dbRecord->getInt('last_cpl_action');
		$this->raceID = $dbRecord->getInt('race_id');
		$this->credits = $dbRecord->getInt('credits');
		$this->experience = $dbRecord->getInt('experience');
		$this->alignment = $dbRecord->getInt('alignment');
		$this->militaryPayment = $dbRecord->getInt('military_payment');
		$this->allianceID = $dbRecord->getInt('alliance_id');
		$this->allianceJoinable = $dbRecord->getInt('alliance_join');
		$this->shipID = $dbRecord->getInt('ship_type_id');
		$this->kills = $dbRecord->getInt('kills');
		$this->deaths = $dbRecord->getInt('deaths');
		$this->assists = $dbRecord->getInt('assists');
		$this->lastPort = $dbRecord->getInt('last_port');
		$this->bank = $dbRecord->getInt('bank');
		$this->zoom = $dbRecord->getInt('zoom');
		$this->displayMissions = $dbRecord->getBoolean('display_missions');
		$this->displayWeapons = $dbRecord->getBoolean('display_weapons');
		$this->forceDropMessages = $dbRecord->getBoolean('force_drop_messages');
		$this->scoutMessageGroupType = $dbRecord->getStringEnum('group_scout_messages', ScoutMessageGroupType::class);
		$this->ignoreGlobals = $dbRecord->getBoolean('ignore_globals');
		$this->newbieWarning = $dbRecord->getBoolean('newbie_warning');
		$this->nameChanged = $dbRecord->getBoolean('name_changed');
		$this->raceChanged = $dbRecord->getBoolean('race_changed');
		$this->combatDronesKamikazeOnMines = $dbRecord->getBoolean('combat_drones_kamikaze_on_mines');
		$this->underAttack = $dbRecord->getBoolean('under_attack');
	}

	/**
	 * Insert a new player into the database. Returns the new player object.
	 */
	public static function createPlayer(int $accountID, int $gameID, string $playerName, int $raceID, bool $isNewbie, bool $npc = false): self {
		$db = Database::getInstance();
		$playerID = $db->transaction(
			function() use ($accountID, $gameID, $playerName, $raceID, $isNewbie, $npc, $db): int {
				// Get the next available player number (start at 1 if no players yet)
				$dbResult = $db->select(
					table: 'player',
					criteria: ['game_id' => $gameID],
					returnColumns: ['player_number'],
					orderBy: ['player_number'],
					order: ['DESC'],
					limit: 1,
					lock: RowLockMode::Update,
				);
				$playerNumber = $dbResult->hasRecord()
					? $dbResult->record()->getInt('player_number') + 1 : 1;

				$time = Epoch::time();
				$startSectorID = 0; // Temporarily put player into non-existent sector
				try {
					$playerID = $db->insertAutoIncrement('player', [
						'account_id' => $accountID,
						'game_id' => $gameID,
						'player_number' => $playerNumber,
						'player_name' => $playerName,
						'race_id' => $raceID,
						'sector_id' => $startSectorID,
						'last_cpl_action' => $time,
						'last_active' => $time,
						'npc' => $db->escapeBoolean($npc),
						'newbie_status' => $db->escapeBoolean($isNewbie),
					]);
				} catch (UniqueConstraintViolationException $err) {
					// Player names must be unique within each game
					try {
						self::getPlayerByPlayerName($playerName, $gameID);
						throw new UserError('That player name already exists.');
					} catch (PlayerNotFound) {
						// Player name does not yet exist, something else went wrong!
						throw $err;
					}
				}

				if ($playerID >= self::FIRST_RESERVED_PLAYER_ID) {
					throw new Exception('The player ID range is full and must be increased.');
				}

				// Check if player name is reserved by someone else
				// (Comes after insertion so we check player_name constraint first)
				try {
					$account = Account::getAccountByHofName($playerName);
					if ($account->getAccountID() !== $accountID) {
						throw new UserError('That player name is reserved by another account. Please contact an admin if you would like to claim this name.');
					}
				} catch (AccountNotFound) {
					// Name is not reserved by another account, we may proceed
				}

				return $playerID;
			},
		);

		$player = self::getPlayer($playerID, forceUpdate: true);
		$player->setSectorID($player->getHome());
		return $player;
	}

	/**
	 * Get array of players whose info can be accessed by this player.
	 * Skips players who are not in the same alliance as this player.
	 *
	 * @return array<self>
	 */
	public function getSharingPlayers(bool $forceUpdate = false): array {
		$results = [$this];

		// Only return this player if not in an alliance
		if (!$this->hasAlliance()) {
			return $results;
		}

		// Get other players who are sharing info for this game.
		// NOTE: game_id=0 means that player shares info for all games.
		$db = Database::getInstance();
		$dbResult = $db->read(
			'SELECT from_account_id FROM account_shares_info WHERE to_account_id = :account_id AND (game_id=0 OR game_id = :game_id)',
			[
				'account_id' => $db->escapeNumber($this->accountID),
				'game_id' => $db->escapeNumber($this->getGameID()),
			],
		);
		foreach ($dbResult->records() as $dbRecord) {
			try {
				$otherPlayer = self::getPlayerByAccountAndGame(
					accountID: $dbRecord->getInt('from_account_id'),
					gameID: $this->getGameID(),
					forceUpdate: $forceUpdate,
				);
			} catch (PlayerNotFound) {
				// Skip players that have not joined this game
				continue;
			}

			// players must be in the same alliance
			if ($this->sameAlliance($otherPlayer)) {
				$results[] = $otherPlayer;
			}
		}
		return $results;
	}

	public function getZoom(): int {
		return $this->zoom;
	}

	protected function setZoom(int $zoom): void {
		// Set the zoom level between [1, 9]
		$zoom = max(1, min(9, $zoom));
		if ($this->zoom === $zoom) {
			return;
		}
		$this->zoom = $zoom;
		$this->hasChanged = true;
	}

	public function increaseZoom(int $zoom): void {
		if ($zoom < 0) {
			throw new Exception('Trying to increase negative zoom.');
		}
		$this->setZoom($this->getZoom() + $zoom);
	}

	public function decreaseZoom(int $zoom): void {
		if ($zoom < 0) {
			throw new Exception('Trying to decrease negative zoom.');
		}
		$this->setZoom($this->getZoom() - $zoom);
	}

	public function isIgnoreGlobals(): bool {
		return $this->ignoreGlobals;
	}

	public function setIgnoreGlobals(bool $bool): void {
		if ($this->ignoreGlobals === $bool) {
			return;
		}
		$this->ignoreGlobals = $bool;
		$this->hasChanged = true;
	}

	public function getAccount(): Account {
		return Account::getAccount($this->getAccountID());
	}

	public function getAccountID(): int {
		return $this->accountID;
	}

	public function getGameID(): int {
		return $this->gameID;
	}

	public function getGame(bool $forceUpdate = false): Game {
		return Game::getGame($this->gameID, $forceUpdate);
	}

	public function getNewbieTurns(): int {
		return $this->newbieTurns;
	}

	public function hasNewbieTurns(): bool {
		return $this->getNewbieTurns() > 0;
	}

	public function setNewbieTurns(int $newbieTurns): void {
		if ($this->newbieTurns === $newbieTurns) {
			return;
		}
		$this->newbieTurns = $newbieTurns;
		$this->hasChanged = true;
	}

	public function getShip(bool $forceUpdate = false): Ship {
		return DatabaseShip::getShip($this, $forceUpdate);
	}

	public function getShipTypeID(): int {
		return $this->shipID;
	}

	/**
	 * Do not call directly. Use DatabaseShip::setTypeID instead.
	 */
	public function setShipTypeID(int $shipID): void {
		if ($this->shipID === $shipID) {
			return;
		}
		$this->shipID = $shipID;
		$this->hasChanged = true;
	}

	/**
	 * @phpstan-assert-if-true !false $this->getCustomShipName()
	 */
	public function hasCustomShipName(): bool {
		return $this->getCustomShipName() !== false;
	}

	public function getCustomShipName(bool $displayImages = true): string|false {
		if (!isset($this->customShipName)) {
			$db = Database::getInstance();
			$dbResult = $db->select('ship_has_name', $this->SQLID);
			if ($dbResult->hasRecord()) {
				$this->customShipName = $dbResult->record()->getString('ship_name');
			} else {
				$this->customShipName = false;
			}
		}
		if ($displayImages || $this->customShipName === false) {
			return $this->customShipName;
		}
		return stripos(haystack: $this->customShipName, needle: '<img') === false
			? $this->customShipName
			: false;
	}

	public function setCustomShipName(string $name): void {
		$db = Database::getInstance();
		$db->replace('ship_has_name', [
			'player_id' => $this->playerID,
			'game_id' => $this->gameID,
			'ship_name' => $name,
		]);
	}

	/**
	 * Get planet owned by this player.
	 * Returns null if this player does not own a planet.
	 */
	public function getPlanet(): ?Planet {
		$db = Database::getInstance();
		$dbResult = $db->select('planet', [
			'owner_player_id' => $this->playerID,
		]);
		if ($dbResult->hasRecord()) {
			$dbRecord = $dbResult->record();
			return Planet::getPlanet($this->getGameID(), $dbRecord->getInt('sector_id'), false, $dbRecord);
		}
		return null;
	}

	public function getSectorPlanet(): Planet {
		return Planet::getPlanet($this->getGameID(), $this->getSectorID());
	}

	public function getSectorPort(): Port {
		return Port::getPort($this->getGameID(), $this->getSectorID());
	}

	public function getSectorID(): int {
		return $this->sectorID;
	}

	public function getSector(): Sector {
		return Sector::getSector($this->getGameID(), $this->getSectorID());
	}

	public function setSectorID(int $sectorID): void {
		if ($this->sectorID === $sectorID) {
			return;
		}

		// Attack results only apply while the player remains in the combat sector.
		// This clears every sector message; currently they are all attack results.
		Database::getInstance()->delete('sector_message', $this->SQLID);

		$port = Port::getPort($this->getGameID(), $this->getSectorID());
		$port->addCachePort($this->getPlayerID()); //Add port of sector we were just in, to make sure it is left totally up to date.

		$this->setLastSectorID($this->getSectorID());
		$this->sectorID = $sectorID;
		$this->actionTaken(new EnterSector(sectorID: $this->getSectorID()));
		$this->hasChanged = true;

		$port = Port::getPort($this->getGameID(), $this->getSectorID());
		$port->addCachePort($this->getPlayerID()); //Add the port of sector we are now in.
	}

	public function getLastSectorID(): int {
		return $this->lastSectorID;
	}

	public function setLastSectorID(int $lastSectorID): void {
		if ($this->lastSectorID === $lastSectorID) {
			return;
		}
		$this->lastSectorID = $lastSectorID;
		$this->hasChanged = true;
	}

	public function getHome(): int {
		// Draft games may have customized home sectors
		if ($this->getGame()->isGameType(Game::GAME_TYPE_DRAFT) && $this->hasAlliance()) {
			$leaderPlayerID = $this->getAlliance()->getLeaderPlayerID();
			$db = Database::getInstance();
			$dbResult = $db->select(
				'draft_leaders',
				[
					'player_id' => $leaderPlayerID,
				],
				['home_sector_id'],
			);
			if ($dbResult->hasRecord()) {
				$homeSectorID = $dbResult->record()->getInt('home_sector_id');
				if ($homeSectorID !== 0) {
					return $homeSectorID;
				}
			}
		}

		// get his home sector
		$hq_id = LOCATION_GROUP_RACIAL_HQS + $this->getRaceID();
		$raceHqSectors = Sector::getLocationSectors($this->getGameID(), $hq_id);
		if (count($raceHqSectors) === 0) {
			// No HQ, default to sector 1
			return 1;
		}
		// If race has multiple HQ's for some reason, use the first one
		return key($raceHqSectors);
	}

	/**
	 * Is player a non-interacting observer (hidden to other players)?
	 */
	public function isObserver(): bool {
		return in_array($this->accountID, Globals::getHiddenPlayers(), true);
	}

	public function isDead(): bool {
		return $this->dead;
	}

	public function isNPC(): bool {
		return $this->npc;
	}

	/**
	 * Is this an NPC that has been hired by a player alliance?
	 */
	public function isHiredNPC(): bool {
		// Currently determined by whether or not alliance leader is an NPC.
		// This should really be tracked in the database directly instead.
		if ($this->isNPC() && $this->hasAlliance()) {
			$alliance = $this->getAlliance();
			if ($alliance->hasLeader() && !$alliance->getLeader()->isNPC()) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Does the player have Newbie status?
	 */
	public function hasNewbieStatus(): bool {
		return $this->newbieStatus;
	}

	/**
	 * Update the player's newbie status if it has changed.
	 * This function queries the account, so use sparingly.
	 */
	public function updateNewbieStatus(): void {
		$accountNewbieStatus = !$this->getAccount()->isVeteran();
		if ($this->newbieStatus !== $accountNewbieStatus) {
			$this->newbieStatus = $accountNewbieStatus;
			$this->hasChanged = true;
		}
	}

	/**
	 * Does this player qualify for new player protections?
	 */
	public function isNewbieCombatant(?self $other = null): bool {
		return $this->hasNewbieStatus()
			&& ($other === null || !$other->hasNewbieStatus())
			&& ($this->getShipTypeID() === SHIP_TYPE_NEWBIE_MERCHANT_VESSEL || $this->getShip()->getAttackRatingWithMaxCDs() <= MAX_ATTACK_RATING_NEWBIE);
	}

	/**
	 * Has this player been designated as the alliance flagship?
	 */
	public function isFlagship(): bool {
		return $this->hasAlliance() && $this->getAlliance()->getFlagshipPlayerID() === $this->getPlayerID();
	}

	public function isPresident(): bool {
		return Council::getPresidentPlayerID($this->getGameID(), $this->getRaceID()) === $this->getPlayerID();
	}

	public function isOnCouncil(): bool {
		return Council::isOnCouncil($this->getGameID(), $this->getRaceID(), $this->getPlayerID());
	}

	public function isDraftLeader(): bool {
		if (!isset($this->draftLeader)) {
			$db = Database::getInstance();
			$dbResult = $db->select('draft_leaders', $this->SQLID);
			$this->draftLeader = $dbResult->hasRecord();
		}
		return $this->draftLeader;
	}

	public function getGPWriter(): string|false {
		if (!isset($this->gpWriter)) {
			$this->gpWriter = false;
			$db = Database::getInstance();
			$dbResult = $db->select('galactic_post_writer', $this->SQLID, ['position']);
			if ($dbResult->hasRecord()) {
				$this->gpWriter = $dbResult->record()->getString('position');
			}
		}
		return $this->gpWriter;
	}

	public function isGPEditor(): bool {
		return $this->getGPWriter() === 'editor';
	}

	public function isForceDropMessages(): bool {
		return $this->forceDropMessages;
	}

	public function setForceDropMessages(bool $bool): void {
		if ($this->forceDropMessages === $bool) {
			return;
		}
		$this->forceDropMessages = $bool;
		$this->hasChanged = true;
	}

	public function getScoutMessageGroupLimit(): int {
		return match ($this->scoutMessageGroupType) {
			ScoutMessageGroupType::Always => 0,
			ScoutMessageGroupType::Auto => MESSAGES_PER_PAGE,
			ScoutMessageGroupType::Never => PHP_INT_MAX,
		};
	}

	public function getScoutMessageGroupType(): ScoutMessageGroupType {
		return $this->scoutMessageGroupType;
	}

	public function setScoutMessageGroupType(ScoutMessageGroupType $setting): void {
		if ($this->scoutMessageGroupType === $setting) {
			return;
		}
		$this->scoutMessageGroupType = $setting;
		$this->hasChanged = true;
	}

	/**
	 * @return int Message ID
	 */
	protected static function doMessageSending(
		int $senderPlayerID,
		int $receiverPlayerID,
		int $messageTypeID,
		string $message,
		int $expires,
		bool $senderDelete = false,
		bool $unread = true,
	): int {
		$message = trim($message);
		$db = Database::getInstance();
		$receiverPlayer = self::getPlayer($receiverPlayerID);
		$gameID = $receiverPlayer->getGameID();
		// Keep track of the message_id so it can be returned
		$insertID = $db->insertAutoIncrement('message', [
			'game_id' => $gameID,
			'player_id' => $receiverPlayerID,
			'message_type_id' => $messageTypeID,
			'message_text' => $message,
			'sender_player_id' => $senderPlayerID,
			'send_time' => Epoch::time(),
			'msg_read' => $db->escapeBoolean(!$unread),
			'expire_time' => $expires,
			'sender_delete' => $db->escapeBoolean($senderDelete),
		]);

		switch ($messageTypeID) {
			case MSG_PLAYER:
				$receiverAccount = $receiverPlayer->getAccount();
				if ($receiverAccount->isValidated() && $receiverAccount->isReceivingMessageNotifications($messageTypeID) && !$receiverAccount->isActive()) {
					$sender = Messages::getMessagePlayer($senderPlayerID, $messageTypeID);
					if ($sender instanceof self) {
						$sender = $sender->getDisplayName();
					}
					$mail = setupMailer();
					$mail->Subject = 'Message Notification';
					$mail->setFrom('notifications@smrealms.de', 'SMR Notifications');
					$bbifiedMessage = 'From: ' . $sender . ' Date: ' . date($receiverAccount->getDateTimeFormat(), Epoch::time()) . "<br/>\r\n<br/>\r\n" . bbify($message, $gameID, true);
					$mail->msgHTML($bbifiedMessage);
					$mail->AltBody = strip_tags($bbifiedMessage);
					$mail->addAddress($receiverAccount->getEmail(), $receiverAccount->getLogin());
					$mail->send();
					$receiverAccount->decreaseMessageNotifications($messageTypeID, 1);
					$receiverAccount->update();
				}
				break;
		}

		return $insertID;
	}

	public function sendMessageToBox(int $boxTypeID, string $message): void {
		// send him the message
		Account::doMessageSendingToBox($this->getAccountID(), $boxTypeID, $message, $this->getGameID());
	}

	public function sendGlobalMessage(string $message, bool $canBeIgnored = true): void {
		if ($canBeIgnored) {
			if ($this->getAccount()->isMailBanned()) {
				throw new UserError('You are currently banned from sending messages');
			}
		}
		$this->sendMessageToBox(BOX_GLOBALS, $message);

		// send to all online player
		$db = Database::getInstance();
		$dbResult = $db->read('SELECT player.player_id
					FROM active_session
					JOIN player USING (game_id, account_id)
					WHERE active_session.last_accessed >= :hidden_time
						AND game_id = :game_id
						AND ignore_globals = \'FALSE\'
						AND player.player_id != :player_id', [
			'hidden_time' => $db->escapeNumber(Epoch::time() - TIME_BEFORE_INACTIVE),
			...$this->SQLID,
			'game_id' => $db->escapeNumber($this->getGameID()),
		]);

		foreach ($dbResult->records() as $dbRecord) {
			$this->sendMessage(
				receiverPlayerID: $dbRecord->getInt('player_id'),
				messageTypeID: MSG_GLOBAL,
				message: $message,
				canBeIgnored: $canBeIgnored,
			);
		}
		$this->sendMessage(
			receiverPlayerID: $this->getPlayerID(),
			messageTypeID: MSG_GLOBAL,
			message: $message,
			canBeIgnored: $canBeIgnored,
			unread: false,
		);
	}

	/**
	 * @return ($canBeIgnored is true ? int|false : int) Message ID
	 */
	public function sendMessage(
		int $receiverPlayerID,
		int $messageTypeID,
		string $message,
		bool $canBeIgnored = true,
		bool $unread = true,
		?int $expires = null,
		bool $senderDelete = false,
	): int|false {
		//get expire time
		if ($canBeIgnored) {
			if ($this->getAccount()->isMailBanned()) {
				throw new UserError('You are currently banned from sending messages');
			}
			// Don't send messages to players ignoring us
			$db = Database::getInstance();
			$dbResult = $db->select('message_blacklist', [
				'player_id' => $receiverPlayerID,
				'blacklisted_player_id' => $this->getPlayerID(), // sender
			]);
			if ($dbResult->hasRecord()) {
				return false;
			}
		}

		$message = word_filter($message);

		// If expires not specified, use default based on message type
		if ($expires === null) {
			$expires = match ($messageTypeID) {
				MSG_GLOBAL => 3600, // 1h
				MSG_PLAYER => 86400 * 31, // 1 month
				MSG_PLANET => 86400 * 7, // 1 week
				MSG_SCOUT => 86400 * 3, // 3 days
				MSG_POLITICAL => 86400 * 31, // 1 month
				MSG_ALLIANCE => 86400 * 31, // 1 month
				MSG_ADMIN => 86400 * 365, // 1 year
				MSG_CASINO => 86400 * 31, // 1 month
				default => 86400 * 7, // 1 week
			};
			$expires += Epoch::time();
		}

		// Do not put scout messages in the sender's sent box
		if ($messageTypeID === MSG_SCOUT) {
			$senderDelete = true;
		}

		// send him the message and return the message_id
		return self::doMessageSending(
			senderPlayerID: $this->getPlayerID(),
			receiverPlayerID: $receiverPlayerID,
			messageTypeID: $messageTypeID,
			message: $message,
			expires: $expires,
			senderDelete: $senderDelete,
			unread: $unread,
		);
	}

	public function sendMessageFromOpAnnounce(
		int $receiverPlayerID,
		string $message,
		?int $expires = null,
	): void {
		// get expire time if not set
		if ($expires === null) {
			$expires = Epoch::time() + 86400 * 14;
		}
		self::doMessageSending(
			senderPlayerID: PLAYER_ID_OP_ANNOUNCE,
			receiverPlayerID: $receiverPlayerID,
			messageTypeID: MSG_ALLIANCE,
			message: $message,
			expires: $expires,
		);
	}

	public function sendMessageFromAllianceCommand(int $receiverPlayerID, string $message): void {
		$expires = Epoch::time() + 86400 * 365;
		self::doMessageSending(
			senderPlayerID: PLAYER_ID_ALLIANCE_COMMAND,
			receiverPlayerID: $receiverPlayerID,
			messageTypeID: MSG_PLAYER,
			message: $message,
			expires: $expires,
		);
	}

	public static function sendMessageFromPlanet(int $receiverPlayerID, string $message): void {
		//get expire time
		$expires = Epoch::time() + 86400 * 31;
		// send him the message
		self::doMessageSending(
			senderPlayerID: PLAYER_ID_PLANET,
			receiverPlayerID: $receiverPlayerID,
			messageTypeID: MSG_PLANET,
			message: $message,
			expires: $expires,
		);
	}

	public static function sendMessageFromPort(int $receiverPlayerID, string $message): void {
		//get expire time
		$expires = Epoch::time() + 86400 * 31;
		// send him the message
		self::doMessageSending(
			senderPlayerID: PLAYER_ID_PORT,
			receiverPlayerID: $receiverPlayerID,
			messageTypeID: MSG_PLAYER,
			message: $message,
			expires: $expires,
		);
	}

	public static function sendMessageFromFedClerk(int $receiverPlayerID, string $message): void {
		$expires = Epoch::time() + 86400 * 365;
		self::doMessageSending(
			senderPlayerID: PLAYER_ID_FED_CLERK,
			receiverPlayerID: $receiverPlayerID,
			messageTypeID: MSG_PLAYER,
			message: $message,
			expires: $expires,
		);
	}

	public static function sendMessageFromAdmin(
		int $receiverPlayerID,
		string $message,
		?int $expires = null,
	): void {
		//get expire time
		if ($expires === null) {
			$expires = Epoch::time() + 86400 * 365;
		}
		// send him the message
		self::doMessageSending(
			senderPlayerID: PLAYER_ID_ADMIN,
			receiverPlayerID: $receiverPlayerID,
			messageTypeID: MSG_ADMIN,
			message: $message,
			expires: $expires,
		);
	}

	public static function sendMessageFromAllianceAmbassador(
		int $receiverPlayerID,
		string $message,
		?int $expires = null,
	): void {
		//get expire time
		if ($expires === null) {
			$expires = Epoch::time() + 86400 * 31;
		}
		// send him the message
		self::doMessageSending(
			senderPlayerID: PLAYER_ID_ALLIANCE_AMBASSADOR,
			receiverPlayerID: $receiverPlayerID,
			messageTypeID: MSG_ALLIANCE,
			message: $message,
			expires: $expires,
		);
	}

	public function sendMessageFromCasino(string $message, ?int $expires = null): void {
		//get expire time
		if ($expires === null) {
			$expires = Epoch::time() + 86400 * 7;
		}
		// send him the message
		self::doMessageSending(
			senderPlayerID: PLAYER_ID_CASINO,
			receiverPlayerID: $this->getPlayerID(),
			messageTypeID: MSG_CASINO,
			message: $message,
			expires: $expires,
		);
	}

	public static function sendMessageFromRace(
		int $raceID,
		int $receiverPlayerID,
		string $message,
		?int $expires = null,
	): void {
		//get expire time
		if ($expires === null) {
			$expires = Epoch::time() + 86400 * 5;
		}
		// send him the message
		self::doMessageSending(
			senderPlayerID: PLAYER_ID_GROUP_RACES + $raceID,
			receiverPlayerID: $receiverPlayerID,
			messageTypeID: MSG_POLITICAL,
			message: $message,
			expires: $expires,
		);
	}

	public function setMessagesRead(int $messageTypeID): void {
		$db = Database::getInstance();
		$db->update(
			'message',
			['msg_read' => $db->escapeBoolean(true)],
			[
				'message_type_id' => $messageTypeID,
				...$this->SQLID,
			],
		);
	}

	public function getSafeAttackRating(): int {
		return max(0, min(8, IFloor($this->getAlignment() / 150) + 4));
	}

	public function hasFederalProtection(): bool {
		$sector = Sector::getSector($this->getGameID(), $this->getSectorID());
		if (!$sector->offersFederalProtection()) {
			return false;
		}

		$ship = $this->getShip();
		if ($ship->hasIllegalGoods()) {
			return false;
		}

		if ($ship->getAttackRating() <= $this->getSafeAttackRating()) {
			foreach ($sector->getFedRaceIDs() as $fedRaceID) {
				if ($this->canBeProtectedByRace($fedRaceID)) {
					return true;
				}
			}
		}

		return false;
	}

	public function canBeProtectedByRace(int $raceID): bool {
		if (!isset($this->canFed)) {
			$this->canFed = [];
			foreach (Race::getAllIDs() as $raceID2) {
				$this->canFed[$raceID2] = $this->getRelation($raceID2) >= ALIGN_FED_PROTECTION;
			}
			$db = Database::getInstance();
			$dbResult = $db->read('SELECT race_id, allowed FROM player_can_fed
								WHERE ' . self::SQL . ' AND expiry > :now', [
				'now' => $db->escapeNumber(Epoch::time()),
				...$this->SQLID,
			]);
			foreach ($dbResult->records() as $dbRecord) {
				$this->canFed[$dbRecord->getInt('race_id')] = $dbRecord->getBoolean('allowed');
			}
		}
		return $this->canFed[$raceID];
	}

	/**
	 * Returns a boolean identifying if the player can currently
	 * participate in battles.
	 */
	public function canFight(): bool {
		return !(
			$this->hasNewbieTurns()
			|| $this->isDead()
			|| $this->isLandedOnPlanet()
			|| $this->hasFederalProtection()
		);
	}

	public function setDead(bool $bool): void {
		if ($this->dead === $bool) {
			return;
		}
		$this->dead = $bool;
		$this->hasChanged = true;
	}

	public function getKills(): int {
		return $this->kills;
	}

	public function increaseKills(int $kills): void {
		if ($kills < 0) {
			throw new Exception('Trying to increase negative kills.');
		}
		$this->setKills($this->kills + $kills);
	}

	public function setKills(int $kills): void {
		if ($this->kills === $kills) {
			return;
		}
		$this->kills = $kills;
		$this->hasChanged = true;
	}

	public function getDeaths(): int {
		return $this->deaths;
	}

	public function increaseDeaths(int $deaths): void {
		if ($deaths < 0) {
			throw new Exception('Trying to increase negative deaths.');
		}
		$this->setDeaths($this->getDeaths() + $deaths);
	}

	public function setDeaths(int $deaths): void {
		if ($this->deaths === $deaths) {
			return;
		}
		$this->deaths = $deaths;
		$this->hasChanged = true;
	}

	public function getAssists(): int {
		return $this->assists;
	}

	public function increaseAssists(int $assists): void {
		if ($assists < 1) {
			throw new Exception('Must increase by a positive number.');
		}
		$this->assists += $assists;
		$this->hasChanged = true;
	}

	public function hasGoodAlignment(): bool {
		return $this->alignment >= ALIGNMENT_GOOD;
	}

	public function hasEvilAlignment(): bool {
		return $this->alignment <= ALIGNMENT_EVIL;
	}

	public function hasNeutralAlignment(): bool {
		return !$this->hasGoodAlignment() && !$this->hasEvilAlignment();
	}

	public function getAlignment(): int {
		return $this->alignment;
	}

	public function increaseAlignment(int $align): void {
		if ($align < 0) {
			throw new Exception('Trying to increase negative align.');
		}
		if ($align === 0) {
			return;
		}
		$align += $this->alignment;
		$this->setAlignment($align);
	}

	public function decreaseAlignment(int $align): void {
		if ($align < 0) {
			throw new Exception('Trying to decrease negative align.');
		}
		if ($align === 0) {
			return;
		}
		$align = $this->alignment - $align;
		$this->setAlignment($align);
	}

	public function setAlignment(int $align): void {
		if ($this->alignment === $align) {
			return;
		}
		$this->alignment = $align;
		$this->hasChanged = true;
	}

	public function getCredits(): int {
		return $this->credits;
	}

	public function getBank(): int {
		return $this->bank;
	}

	/**
	 * Increases personal bank account up to the maximum allowed credits.
	 * Returns the amount that was actually added to handle overflow.
	 */
	public function increaseBank(int $credits): int {
		if ($credits === 0) {
			return 0;
		}
		if ($credits < 0) {
			throw new Exception('Trying to increase negative credits.');
		}
		$newTotal = min($this->bank + $credits, MAX_MONEY);
		$actualAdded = $newTotal - $this->bank;
		$this->setBank($newTotal);
		return $actualAdded;
	}

	public function decreaseBank(int $credits): void {
		if ($credits === 0) {
			return;
		}
		if ($credits < 0) {
			throw new Exception('Trying to decrease negative credits.');
		}
		$newTotal = $this->bank - $credits;
		$this->setBank($newTotal);
	}

	public function setBank(int $credits): void {
		if ($this->bank === $credits) {
			return;
		}
		if ($credits < 0) {
			throw new Exception('Trying to set negative credits.');
		}
		if ($credits > MAX_MONEY) {
			throw new Exception('Trying to set more than max credits.');
		}
		$this->bank = $credits;
		$this->hasChanged = true;
	}

	public function getExperience(): int {
		return $this->experience;
	}

	/**
	 * Returns the percent progress towards the next level.
	 * This value is rounded because it is used primarily in HTML img widths.
	 */
	public function getNextLevelPercentAcquired(): int {
		$currentLevelExp = $this->getLevel()->expRequired;
		$nextLevelExp = $this->getLevel()->next()->expRequired;
		if ($nextLevelExp === $currentLevelExp) {
			return 100;
		}
		return max(0, min(100, IRound(($this->getExperience() - $currentLevelExp) / ($nextLevelExp - $currentLevelExp) * 100)));
	}

	public function getNextLevelPercentRemaining(): int {
		return 100 - $this->getNextLevelPercentAcquired();
	}

	public function setExperience(int $experience): void {
		if ($this->experience === $experience) {
			return;
		}
		if ($experience < MIN_EXPERIENCE) {
			$experience = MIN_EXPERIENCE;
		}
		if ($experience > MAX_EXPERIENCE) {
			$experience = MAX_EXPERIENCE;
		}
		$this->experience = $experience;
		$this->hasChanged = true;

		// Since exp has changed, invalidate the player level so that it can
		// be recomputed next time it is queried (in case it has changed).
		$this->level = null;
	}

	/**
	 * Increases onboard credits up to the maximum allowed credits.
	 * Returns the amount that was actually added to handle overflow.
	 */
	public function increaseCredits(int $credits): int {
		if ($credits === 0) {
			return 0;
		}
		if ($credits < 0) {
			throw new Exception('Trying to increase negative credits.');
		}
		$newTotal = min($this->credits + $credits, MAX_MONEY);
		$actualAdded = $newTotal - $this->credits;
		$this->setCredits($newTotal);
		return $actualAdded;
	}

	public function decreaseCredits(int $credits): void {
		if ($credits === 0) {
			return;
		}
		if ($credits < 0) {
			throw new Exception('Trying to decrease negative credits.');
		}
		$newTotal = $this->credits - $credits;
		$this->setCredits($newTotal);
	}

	public function setCredits(int $credits): void {
		if ($this->credits === $credits) {
			return;
		}
		if ($credits < 0) {
			throw new Exception('Trying to set negative credits.');
		}
		if ($credits > MAX_MONEY) {
			throw new Exception('Trying to set more than max credits.');
		}
		$this->credits = $credits;
		$this->hasChanged = true;
	}

	public function increaseExperience(int $experience): void {
		if ($experience < 0) {
			throw new Exception('Trying to increase negative experience.');
		}
		if ($experience === 0) {
			return;
		}
		$newExperience = $this->experience + $experience;
		$this->setExperience($newExperience);
		$this->increaseHOF($experience, ['Experience', 'Total', 'Gain'], HOF_PUBLIC);
	}

	public function decreaseExperience(int $experience): void {
		if ($experience < 0) {
			throw new Exception('Trying to decrease negative experience.');
		}
		if ($experience === 0) {
			return;
		}
		$newExperience = $this->experience - $experience;
		$this->setExperience($newExperience);
		$this->increaseHOF($experience, ['Experience', 'Total', 'Loss'], HOF_PUBLIC);
	}

	public function isLandedOnPlanet(): bool {
		return $this->landedOnPlanet;
	}

	public function setLandedOnPlanet(bool $bool): void {
		if ($this->landedOnPlanet === $bool) {
			return;
		}
		$this->landedOnPlanet = $bool;
		$this->hasChanged = true;
	}

	public function getLevel(): PlayerLevel {
		// The level is cached for performance reasons unless `setExperience`
		// is called and the player's experience changes.
		if (!isset($this->level)) {
			$this->level = PlayerLevel::get($this->getExperience());
		}
		return $this->level;
	}

	/**
	 * Returns the numerical level of the player (e.g. 1-50).
	 */
	public function getLevelID(): int {
		return $this->getLevel()->id;
	}

	public function getLevelName(): string {
		$level_name = $this->getLevel()->name;
		if ($this->isPresident()) {
			$level_name = '<img src="images/council_president.png" title="' . Race::getName($this->getRaceID()) . ' President" height="12" width="16" />&nbsp;' . $level_name;
		}
		return $level_name;
	}

	public function getMaxLevel(): int {
		return PlayerLevel::getMax();
	}

	public function getPlayerID(): int {
		return $this->playerID;
	}

	/**
	 * Display ID associated with player, based on game join order.
	 */
	public function getPlayerNumber(): int {
		return $this->playerNumber;
	}

	/**
	 * Returns the player name.
	 * Use getDisplayName or getLinkedDisplayName for HTML-safe versions.
	 */
	public function getPlayerName(): string {
		return $this->playerName;
	}

	public function setPlayerName(string $name): void {
		$this->playerName = $name;
		$this->hasChanged = true;
	}

	/**
	 * Returns the decorated player name, suitable for HTML display.
	 */
	public function getDisplayName(bool $includeAlliance = false, bool $colorByAlignment = true): string {
		$return = htmlentities($this->playerName) . ' (' . $this->getPlayerNumber() . ')';
		if ($colorByAlignment) {
			$return = get_colored_text($this->getAlignment(), $return);
		}
		if ($this->isNPC()) {
			$return .= ' <span class="npcColour">[NPC]</span>';
		}
		if ($includeAlliance) {
			$return .= ' (' . $this->getAllianceDisplayName() . ')';
		}
		return $return;
	}

	public function getBBLink(): string {
			return '[player=' . $this->getPlayerNumber() . ']';
	}

	public function getLinkedDisplayName(bool $includeAlliance = true): string {
		$return = create_link($this->getTraderSearchHREF(), $this->getDisplayName());
		if ($includeAlliance) {
			$return .= ' (' . $this->getAllianceDisplayName(true) . ')';
		}
		return $return;
	}

	/**
	 * Change a player's name, with name validation.
	 *
	 * @throws \Smr\Exceptions\UserError When the new name is not permitted.
	 */
	public function changePlayerName(string $name): void {
		// Check if the player already has this name (case-sensitive)
		if ($this->getPlayerName() === $name) {
			throw new UserError('Your player already has that name!');
		}

		// Make sure the name passes some basic character requirements
		DisplayNameValidator::validate($name);

		// Check if name is in use by any other player.
		try {
			$other = self::getPlayerByPlayerName($name, $this->getGameID());
			// The player_name field has case-insensitive collation, so if we
			// find our own player, then it is because the new name has a
			// different case (since we did a case-sensitive identity check
			// above), and we allow it to be changed.
			if (!$this->equals($other)) {
				throw new UserError('That name is already being used in this game!');
			}
		} catch (PlayerNotFound) {
			// Name is not in use, continue.
		}

		// Check if player name is reserved by someone else
		try {
			$other = Account::getAccountByHofName($name);
			if ($this->getAccountID() !== $other->getAccountID()) {
				throw new UserError('That player name is reserved by another account. Please contact an admin if you would like to claim this name.');
			}
		} catch (AccountNotFound) {
			// Name is not reserved by another account, we may proceed
		}

		$this->setPlayerName($name);
	}

	/**
	 * Use this method when the player is changing their own name.
	 * This will flag the player as having used their free name change.
	 */
	public function changePlayerNameByPlayer(string $playerName): void {
		$this->changePlayerName($playerName);
		$this->setNameChanged(true);
	}

	public function isNameChanged(): bool {
		return $this->nameChanged;
	}

	public function setNameChanged(bool $bool): void {
		$this->nameChanged = $bool;
		$this->hasChanged = true;
	}

	public function isRaceChanged(): bool {
		return $this->raceChanged;
	}

	public function setRaceChanged(bool $raceChanged): void {
		$this->raceChanged = $raceChanged;
		$this->hasChanged = true;
	}

	public function canChangeRace(): bool {
		return !$this->isRaceChanged() && (Epoch::time() - $this->getGame()->getStartTime() < TIME_FOR_RACE_CHANGE);
	}

	public static function getColouredRaceNameOrDefault(int $otherRaceID, ?self $player = null, bool $linked = false): string {
		$relations = 0;
		if ($player !== null) {
			$relations = $player->getRelation($otherRaceID);
		}
		return Globals::getColouredRaceName($otherRaceID, $relations, $linked);
	}

	public function getColouredRaceName(int $otherRaceID, bool $linked = false): string {
		return self::getColouredRaceNameOrDefault($otherRaceID, $this, $linked);
	}

	public function setRaceID(int $raceID): void {
		if ($this->raceID === $raceID) {
			return;
		}
		$this->raceID = $raceID;
		$this->hasChanged = true;
	}

	public function isAllianceLeader(bool $forceUpdate = false): bool {
		return $this->getPlayerID() === $this->getAlliance($forceUpdate)->getLeaderPlayerID();
	}

	public function getAlliance(bool $forceUpdate = false): Alliance {
		return Alliance::getAlliance($this->getAllianceID(), $this->getGameID(), $forceUpdate);
	}

	public function getAllianceID(): int {
		return $this->allianceID;
	}

	public function hasAlliance(): bool {
		return $this->getAllianceID() !== 0;
	}

	/**
	 * Not called directly. See joinAlliance and leaveAlliance.
	 */
	protected function setAllianceID(int $ID): void {
		if ($this->allianceID === $ID) {
			return;
		}
		$this->allianceID = $ID;
		$this->hasChanged = true;
	}

	public function getAllianceBBLink(): string {
		return $this->hasAlliance() ? $this->getAlliance()->getAllianceBBLink() : $this->getAllianceDisplayName();
	}

	public function getAllianceDisplayName(bool $linked = false, bool $includeAllianceID = false): string {
		if (!$this->hasAlliance()) {
			return 'No Alliance';
		}
		return $this->getAlliance()->getAllianceDisplayName($linked, $includeAllianceID);
	}

	public function getAllianceRole(?int $allianceID = null): int {
		if ($allianceID === null) {
			$allianceID = $this->getAllianceID();
		}
		if (!isset($this->allianceRoles[$allianceID])) {
			$this->allianceRoles[$allianceID] = 0;
			$db = Database::getInstance();
			$dbResult = $db->select(
				'player_has_alliance_role',
				['alliance_id' => $allianceID, ...$this->SQLID],
				['role_id'],
			);
			if ($dbResult->hasRecord()) {
				$this->allianceRoles[$allianceID] = $dbResult->record()->getInt('role_id');
			}
		}
		return $this->allianceRoles[$allianceID];
	}

	public function leaveAlliance(?self $kickedBy = null): void {
		$alliance = $this->getAlliance();
		if ($kickedBy !== null && !$kickedBy->equals($this)) {
			$kickedBy->sendMessage(
				receiverPlayerID: $this->getPlayerID(),
				messageTypeID: MSG_PLAYER,
				message: 'You were kicked out of the alliance!',
				canBeIgnored: false,
			);
			$this->log(LOG_TYPE_ALLIANCE, 'was kicked from alliance ' . $alliance->getAllianceName() . ' by ' . $kickedBy->getAccount()->getLogin() . ' (' . $kickedBy->getPlayerName() . ')');
			$kickedBy->log(LOG_TYPE_ALLIANCE, 'kicked ' . $this->getAccount()->getLogin() . ' (' . $this->getPlayerName() . ') from alliance ' . $alliance->getAllianceName());
			if ($alliance->hasLeader() && !$kickedBy->equals($alliance->getLeader())) {
				$this->sendMessage(
					receiverPlayerID: $alliance->getLeaderPlayerID(),
					messageTypeID: MSG_PLAYER,
					message: 'I was kicked from your alliance by ' . $kickedBy->getBBLink(),
				);
			}
		} elseif ($this->isAllianceLeader()) {
			$this->log(LOG_TYPE_ALLIANCE, 'disbanded alliance ' . $alliance->getAllianceName());
		} else {
			$this->log(LOG_TYPE_ALLIANCE, 'left alliance: ' . $alliance->getAllianceName());
			if ($alliance->hasLeader()) {
				$this->sendMessage(
					receiverPlayerID: $alliance->getLeaderPlayerID(),
					messageTypeID: MSG_PLAYER,
					message: 'I left your alliance!',
					canBeIgnored: false,
				);
			}
		}

		// Don't have a delay for switching alliance after leaving NHA, or for disbanding an alliance.
		if (!$this->isAllianceLeader() && !$alliance->isNHA() && !$alliance->isNpcForHire()) {
			$this->setAllianceJoinable(Epoch::time() + self::TIME_FOR_ALLIANCE_SWITCH);
			$alliance->getLeader()->setAllianceJoinable(Epoch::time() + self::TIME_FOR_ALLIANCE_SWITCH); //We set the joinable time for leader here, that way a single player alliance won't cause a player to wait before switching.
		}

		$this->setAllianceID(0);
		$db = Database::getInstance();
		$db->delete('player_has_alliance_role', $this->SQLID);

		// Update the alliance cache
		unset(self::$CACHE_ALLIANCE_PLAYERS[$this->gameID][$alliance->getAllianceID()][$this->playerID]);
	}

	/**
	 * Join an alliance (used for both Leader and New Member roles)
	 */
	public function joinAlliance(int $allianceID, bool $log = true): void {
		$this->setAllianceID($allianceID);

		$alliance = $this->getAlliance();

		if (!$this->isAllianceLeader()) {
			if ($alliance->getLeaderPlayerID() !== 0) {
				$this->sendMessage(
					receiverPlayerID: $alliance->getLeaderPlayerID(),
					messageTypeID: MSG_PLAYER,
					message: 'I joined your alliance!',
					canBeIgnored: false,
				);
			}
			$roleID = ALLIANCE_ROLE_NEW_MEMBER;
		} else {
			$roleID = ALLIANCE_ROLE_LEADER;
		}
		$db = Database::getInstance();
		$db->insert('player_has_alliance_role', [
			'player_id' => $this->playerID,
			'game_id' => $this->gameID,
			'role_id' => $roleID,
			'alliance_id' => $this->getAllianceID(),
		]);

		// Update the alliance cache if already populated
		if (isset(self::$CACHE_ALLIANCE_PLAYERS[$this->gameID][$alliance->getAllianceID()])) {
			self::$CACHE_ALLIANCE_PLAYERS[$this->gameID][$alliance->getAllianceID()][$this->playerID] = $this;
		}

		if ($log) {
			$this->log(LOG_TYPE_ALLIANCE, 'joined alliance: ' . $alliance->getAllianceName());
		}
	}

	public function getAllianceJoinable(): int {
		return $this->allianceJoinable;
	}

	private function setAllianceJoinable(int $time): void {
		if ($this->allianceJoinable === $time) {
			return;
		}
		$this->allianceJoinable = $time;
		$this->hasChanged = true;
	}

	/**
	 * Invites a player to this player's alliance.
	 */
	public function sendAllianceInvitation(
		int $receiverPlayerID,
		string $message,
		int $expires,
	): void {
		if (!$this->hasAlliance()) {
			throw new Exception('Must be in an alliance to send alliance invitations');
		}
		// Send message to invited player
		$messageID = $this->sendMessage(
			receiverPlayerID: $receiverPlayerID,
			messageTypeID: MSG_PLAYER,
			message: $message,
			canBeIgnored: false,
			unread: true,
			expires: $expires,
			senderDelete: true,
		);
		AllianceInvite::send(
			allianceID: $this->getAllianceID(),
			gameID: $this->getGameID(),
			receiverPlayerID: $receiverPlayerID,
			senderPlayerID: $this->getPlayerID(),
			messageID: $messageID,
			expires: $expires,
		);
	}

	public function isCombatDronesKamikazeOnMines(): bool {
		return $this->combatDronesKamikazeOnMines;
	}

	public function setCombatDronesKamikazeOnMines(bool $bool): void {
		if ($this->combatDronesKamikazeOnMines === $bool) {
			return;
		}
		$this->combatDronesKamikazeOnMines = $bool;
		$this->hasChanged = true;
	}

	protected function getPersonalRelationsData(): void {
		if (!isset($this->personalRelations)) {
			//get relations
			$this->personalRelations = [];
			foreach (Race::getAllIDs() as $raceID) {
				$this->personalRelations[$raceID] = 0;
			}
			$db = Database::getInstance();
			$dbResult = $db->select('player_has_relation', $this->SQLID, ['race_id', 'relation']);
			foreach ($dbResult->records() as $dbRecord) {
				$this->personalRelations[$dbRecord->getInt('race_id')] = $dbRecord->getInt('relation');
			}
		}
	}

	/**
	 * @return array<int, int>
	 */
	public function getPersonalRelations(): array {
		$this->getPersonalRelationsData();
		return $this->personalRelations;
	}

	/**
	 * Get personal relations with a race
	 */
	public function getPersonalRelation(int $raceID): int {
		$rels = $this->getPersonalRelations();
		return $rels[$raceID];
	}

	/**
	 * Get total relations with all races (personal + political)
	 *
	 * @return array<int, int>
	 */
	public function getRelations(): array {
		if (!isset($this->relations)) {
			//get relations
			$raceRelations = Globals::getRaceRelations($this->getGameID(), $this->getRaceID());
			$personalRels = $this->getPersonalRelations(); // make sure they're initialised.
			$this->relations = [];
			foreach (Race::getAllIDs() as $raceID) {
				$this->relations[$raceID] = $personalRels[$raceID] + $raceRelations[$raceID];
			}
		}
		return $this->relations;
	}

	/**
	 * Get total relations with a race (personal + political)
	 */
	public function getRelation(int $raceID): int {
		$rels = $this->getRelations();
		return $rels[$raceID];
	}

	/**
	 * Increases personal relations from trading $numGoods units with the race
	 * of the port given by $raceID.
	 */
	public function increaseRelationsByTrade(int $numGoods, int $raceID): void {
		$relations = ICeil(min($numGoods, 300) / 30);
		//Cap relations to a max of 1 after 500 have been reached
		if ($this->getPersonalRelation($raceID) + $relations >= 500) {
			$relations = max(1, min($relations, 500 - $this->getPersonalRelation($raceID)));
		}
		$this->increaseRelations($relations, $raceID);
	}

	/**
	 * Decreases personal relations from trading failures, e.g. rejected
	 * bargaining and getting caught stealing.
	 */
	public function decreaseRelationsByTrade(int $numGoods, int $raceID): void {
		$relations = ICeil(min($numGoods, 300) / 30);
		$this->decreaseRelations($relations, $raceID);
	}

	/**
	 * Increase personal relations.
	 */
	public function increaseRelations(int $relations, int $raceID): void {
		if ($relations < 0) {
			throw new Exception('Trying to increase negative relations.');
		}
		if ($relations === 0) {
			return;
		}
		$relations += $this->getPersonalRelation($raceID);
		$this->setRelations($relations, $raceID);
	}

	/**
	 * Decrease personal relations.
	 */
	public function decreaseRelations(int $relations, int $raceID): void {
		if ($relations < 0) {
			throw new Exception('Trying to decrease negative relations.');
		}
		if ($relations === 0) {
			return;
		}
		$relations = $this->getPersonalRelation($raceID) - $relations;
		$this->setRelations($relations, $raceID);
	}

	/**
	 * Set personal relations.
	 */
	public function setRelations(int $relations, int $raceID): void {
		$this->getRelations();
		$relations = max(MIN_PERSONAL_RELATIONS, min(MAX_PERSONAL_RELATIONS, $relations));
		if ($this->personalRelations[$raceID] === $relations) {
			return;
		}
		$relationsDiff = IRound($relations - $this->personalRelations[$raceID]);
		$this->personalRelations[$raceID] = $relations;
		$this->relations[$raceID] += $relationsDiff;
		$db = Database::getInstance();
		$db->replace('player_has_relation', [
			...$this->SQLID,
			'game_id' => $this->gameID,
			'race_id' => $raceID,
			'relation' => $this->personalRelations[$raceID],
		]);
	}

	/**
	 * Set any starting personal relations bonuses or penalties.
	 */
	public function giveStartingRelations(): void {
		if ($this->getRaceID() === RACE_ALSKANT) {
			// Give Alskants bonus personal relations to start.
			foreach (Race::getAllIDs() as $raceID) {
				$this->setRelations(ALSKANT_BONUS_RELATIONS, $raceID);
			}
		}
	}

	public function getLastNewsUpdate(): int {
		return $this->lastNewsUpdate;
	}

	private function setLastNewsUpdate(int $time): void {
		if ($this->lastNewsUpdate === $time) {
			return;
		}
		$this->lastNewsUpdate = $time;
		$this->hasChanged = true;
	}

	public function updateLastNewsUpdate(): void {
		$this->setLastNewsUpdate(Epoch::time());
	}

	public function getLastPort(): int {
		return $this->lastPort;
	}

	public function setLastPort(int $lastPort): void {
		if ($this->lastPort === $lastPort) {
			return;
		}
		$this->lastPort = $lastPort;
		$this->hasChanged = true;
	}

	public function getPlottedCourse(): Path|false {
		if (!isset($this->plottedCourse)) {
			// check if we have a course plotted
			$db = Database::getInstance();
			$dbResult = $db->select('player_plotted_course', $this->SQLID, ['course']);

			if ($dbResult->hasRecord()) {
				// get the course back
				$this->plottedCourse = $dbResult->record()->getClass('course', Path::class);
			} else {
				$this->plottedCourse = false;
			}
		}

		// Update the plotted course if we have moved since the last query
		if ($this->plottedCourse !== false && $this->plottedCourse->getStartSectorID() !== $this->getSectorID()) {
			if ($this->plottedCourse->getEndSectorID() === $this->getSectorID()) {
				// We have reached our destination
				$this->deletePlottedCourse();
			} elseif ($this->plottedCourse->getNextOnPath() === $this->getSectorID()) {
				// We have walked into the next sector of the course
				$this->plottedCourse->followPath();
				$this->setPlottedCourse($this->plottedCourse);
			} elseif ($this->plottedCourse->isInPath($this->getSectorID())) {
				// We have skipped to some later sector in the course
				$this->plottedCourse->skipToSector($this->getSectorID());
				$this->setPlottedCourse($this->plottedCourse);
			}
		}
		return $this->plottedCourse;
	}

	public function setPlottedCourse(Path $plottedCourse): void {
		$this->plottedCourse = $plottedCourse;
		$db = Database::getInstance();
		$db->replace('player_plotted_course', [
			...$this->SQLID,
			'game_id' => $this->gameID,
			'course' => $db->escapeObject($this->plottedCourse),
		]);
	}

	/**
	 * @phpstan-assert-if-true !false $this->getPlottedCourse()
	 */
	public function hasPlottedCourse(): bool {
		return $this->getPlottedCourse() !== false;
	}

	public function isPartOfCourse(Sector $sector): bool {
		return $this->hasPlottedCourse() && $this->getPlottedCourse()->isInPath($sector->getSectorID());
	}

	public function deletePlottedCourse(): void {
		$this->plottedCourse = false;
		$db = Database::getInstance();
		$db->delete('player_plotted_course', $this->SQLID);
	}

	/**
	 * Computes the turn cost and max misjump between current and target sector
	 *
	 * @throws \Smr\Exceptions\PathNotFound
	 * @return array<string, int>
	 */
	public function getJumpInfo(Sector $targetSector): array {
		$path = Plotter::findDistanceToX($targetSector, $this->getSector(), true);
		$distance = $path->getDistance();

		$turnCost = max(TURNS_JUMP_MINIMUM, IRound($distance * TURNS_PER_JUMP_DISTANCE));
		$maxMisjump = max(0, IRound(($distance - $turnCost) * MISJUMP_DISTANCE_DIFF_FACTOR / (1 + $this->getLevelID() * MISJUMP_LEVEL_FACTOR)));
		return ['turn_cost' => $turnCost, 'max_misjump' => $maxMisjump];
	}

	public function __sleep() {
		return ['accountID', 'gameID', 'sectorID', 'alignment', 'playerID', 'playerName', 'playerNumber', 'npc'];
	}

	/**
	 * @return array<int, StoredDestination>
	 */
	public function getStoredDestinations(): array {
		if (!isset($this->storedDestinations)) {
			$this->storedDestinations = [];
			$db = Database::getInstance();
			$dbResult = $db->select('player_stored_sector', $this->SQLID);
			foreach ($dbResult->records() as $dbRecord) {
				$sectorID = $dbRecord->getInt('sector_id');
				$this->storedDestinations[$sectorID] = new StoredDestination(
					sectorID: $sectorID,
					label: $dbRecord->getString('label'),
					offsetTop: $dbRecord->getInt('offset_top'),
					offsetLeft: $dbRecord->getInt('offset_left'),
				);
			}
		}
		return $this->storedDestinations;
	}

	public function moveDestinationButton(int $sectorID, int $offsetTop, int $offsetLeft): void {
		$this->getStoredDestinations(); // make sure property is initialized

		if ($offsetLeft < 0 || $offsetLeft > 500 || $offsetTop < 0 || $offsetTop > 300) {
			throw new UserError('The saved sector must be in the box!');
		}

		if (!isset($this->storedDestinations[$sectorID])) {
			throw new UserError('You do not have a saved sector for #' . $sectorID);
		}

		// Replace destination with updated offsets
		$this->storedDestinations[$sectorID] = new StoredDestination(
			sectorID: $sectorID,
			label: $this->storedDestinations[$sectorID]->label,
			offsetTop: $offsetTop,
			offsetLeft: $offsetLeft,
		);
		$db = Database::getInstance();
		$db->update(
			'player_stored_sector',
			[
				'offset_left' => $offsetLeft,
				'offset_top' => $offsetTop,
			],
			[
				'sector_id' => $sectorID,
				...$this->SQLID,
			],
		);
	}

	public function addDestinationButton(int $sectorID, string $label): void {
		$this->getStoredDestinations(); // make sure property is initialized

		if (!Sector::sectorExists($this->getGameID(), $sectorID)) {
			throw new UserError('You want to add a non-existent sector?');
		}

		// sector already stored ?
		if (isset($this->storedDestinations[$sectorID])) {
			throw new UserError('Sector already stored!');
		}

		$this->storedDestinations[$sectorID] = new StoredDestination(
			label: $label,
			sectorID: $sectorID,
			offsetTop: 1,
			offsetLeft: 1,
		);

		$db = Database::getInstance();
		$db->insert('player_stored_sector', [
			...$this->SQLID,
			'game_id' => $this->gameID,
			'sector_id' => $sectorID,
			'label' => $label,
			'offset_top' => 1,
			'offset_left' => 1,
		]);
	}

	public function deleteDestinationButton(int $sectorID): void {
		$this->getStoredDestinations(); // make sure property is initialized

		if (!isset($this->storedDestinations[$sectorID])) {
			throw new Exception('Could not find stored destination');
		}

		$db = Database::getInstance();
		$db->delete('player_stored_sector', [
			'sector_id' => $sectorID,
			'player_id' => $this->playerID,
		]);
		unset($this->storedDestinations[$sectorID]);
	}

	/**
	 * @return array<string, TickerData>
	 */
	public function getTickers(): array {
		if (!isset($this->tickers)) {
			$this->tickers = [];
			//get ticker info
			$db = Database::getInstance();
			$dbResult = $db->read('SELECT type,time,expires,recent FROM player_has_ticker WHERE ' . self::SQL . ' AND expires > :now', [
				'now' => $db->escapeNumber(Epoch::time()),
				...$this->SQLID,
			]);
			foreach ($dbResult->records() as $dbRecord) {
				$this->tickers[$dbRecord->getString('type')] = [
					'Type' => $dbRecord->getString('type'),
					'Time' => $dbRecord->getInt('time'),
					'Expires' => $dbRecord->getInt('expires'),
					'Recent' => $dbRecord->getString('recent'),
				];
			}
		}
		return $this->tickers;
	}

	public function hasTickers(): bool {
		return count($this->getTickers()) > 0;
	}

	/**
	 * @return TickerData|false
	 */
	public function getTicker(string $tickerType): array|false {
		$tickers = $this->getTickers();
		return $tickers[$tickerType] ?? false;
	}

	public function hasTicker(string $tickerType): bool {
		return $this->getTicker($tickerType) !== false;
	}

	public function getMilitaryPayment(): int {
		return $this->militaryPayment;
	}

	public function hasMilitaryPayment(): bool {
		return $this->getMilitaryPayment() > 0;
	}

	public function setMilitaryPayment(int $amount): void {
		if ($this->militaryPayment === $amount) {
			return;
		}
		$this->militaryPayment = $amount;
		$this->hasChanged = true;
	}

	public function increaseMilitaryPayment(int $amount): void {
		if ($amount < 0) {
			throw new Exception('Trying to increase negative military payment.');
		}
		$this->setMilitaryPayment($this->getMilitaryPayment() + $amount);
	}

	public function decreaseMilitaryPayment(int $amount): void {
		if ($amount < 0) {
			throw new Exception('Trying to decrease negative military payment.');
		}
		$this->setMilitaryPayment($this->getMilitaryPayment() - $amount);
	}

	/**
	 * Get bounties that can be claimed by this player.
	 *
	 * @return array<Bounty>
	 */
	public function getClaimableBounties(?BountyType $type = null): array {
		return Bounty::getClaimableByPlayer($this, $type);
	}

	/**
	 * @return array<int, Bounty>
	 */
	public function getBounties(): array {
		if (!isset($this->bounties)) {
			$this->bounties = Bounty::getPlacedOnPlayer($this);
		}
		return $this->bounties;
	}

	/**
	 * @phpstan-assert-if-false array{} $this->getBounties()
	 */
	public function hasBounties(): bool {
		return count($this->getBounties()) > 0;
	}

	protected function createBounty(BountyType $type): Bounty {
		$bounty = new Bounty(
			targetPlayerID: $this->playerID,
			bountyID: null,
			gameID: $this->gameID,
			type: $type,
		);
		$this->bounties[] = $bounty;
		return $bounty;
	}

	public function getActiveBounty(BountyType $type): Bounty {
		foreach ($this->getBounties() as $bounty) {
			if ($bounty->isActive() && $bounty->type === $type) {
				return $bounty;
			}
		}
		return $this->createBounty($type);
	}

	public function hasActiveBounty(BountyType $type): bool {
		return array_any(
			$this->getBounties(),
			fn($bounty) => $bounty->isActive() && $bounty->type === $type,
		);
	}

	/**
	 * Mark all active bounties on this player as claimable by $claimer
	 */
	public function setBountiesClaimable(self $claimer): void {
		foreach ($this->getBounties() as $bounty) {
			if ($bounty->isActive()) {
				$bounty->setClaimable($claimer->getPlayerID());
			}
		}
	}

	protected function getHOFData(): void {
		if (!isset($this->HOF)) {
			//Get Player HOF
			$db = Database::getInstance();
			$dbResult = $db->select('player_hof', $this->SQLID, ['type', 'amount']);
			$this->HOF = [];
			foreach ($dbResult->records() as $dbRecord) {
				$this->HOF[$dbRecord->getString('type')] = $dbRecord->getFloat('amount');
			}
			self::getHOFVis();
		}
	}

	/**
	 * @return array<string, string>
	 */
	public static function getHOFVis(): array {
		if (!isset(self::$HOFVis)) {
			//Get Player HOF Vis
			$db = Database::getInstance();
			$dbResult = $db->select('hof_visibility');
			self::$HOFVis = [];
			foreach ($dbResult->records() as $dbRecord) {
				self::$HOFVis[$dbRecord->getString('type')] = $dbRecord->getString('visibility');
			}
			// Add non-database types
			self::$HOFVis[HOF_TYPE_DONATION] = HOF_PUBLIC;
			self::$HOFVis[HOF_TYPE_USER_SCORE] = HOF_PUBLIC;
		}
		return self::$HOFVis;
	}

	/**
	 * @param array<string> $typeList
	 */
	public function getHOF(array $typeList): float {
		$this->getHOFData();
		return $this->HOF[implode(':', $typeList)] ?? 0;
	}

	/**
	 * @param array<string> $typeList
	 */
	public function increaseHOF(float $amount, array $typeList, string $visibility): void {
		if ($amount < 0) {
			throw new Exception('Trying to increase negative HOF: ' . implode(':', $typeList));
		}
		if ($amount === 0.0) {
			return;
		}
		$this->setHOF($this->getHOF($typeList) + $amount, $typeList, $visibility);
	}

	/**
	 * @param array<string> $typeList
	 */
	public function decreaseHOF(float $amount, array $typeList, string $visibility): void {
		if ($amount < 0) {
			throw new Exception('Trying to decrease negative HOF: ' . implode(':', $typeList));
		}
		if ($amount === 0.0) {
			return;
		}
		$this->setHOF($this->getHOF($typeList) - $amount, $typeList, $visibility);
	}

	/**
	 * @param array<string> $typeList
	 */
	public function setHOF(float $amount, array $typeList, string $visibility): void {
		if ($this->isNPC()) {
			// Don't store HOF for NPCs.
			return;
		}

		if ($this->getHOF($typeList) === $amount) {
			return;
		}

		$hofType = implode(':', $typeList);
		if ((self::$HOFVis[$hofType] ?? null) !== $visibility) {
			self::$hasHOFVisChanged[$hofType] = true;
		}
		self::$HOFVis[$hofType] = $visibility;

		if (!isset($this->HOF[$hofType])) {
			$this->hasHOFChanged[$hofType] = self::HOF_NEW;
		} else {
			$this->hasHOFChanged[$hofType] = self::HOF_CHANGED;
		}
		$this->HOF[$hofType] = $amount;
	}

	public function isUnderAttack(): bool {
		return $this->underAttack;
	}

	public function setUnderAttack(bool $value): void {
		if ($this->underAttack === $value) {
			return;
		}
		$this->underAttack = $value;
		$this->hasChanged = true;
	}

	public function killPlayer(int $sectorID): void {
		$sector = Sector::getSector($this->getGameID(), $sectorID);
		//msg taken care of in trader_att_proc.php
		// forget plotted course
		$this->deletePlottedCourse();

		$sector->diedHere($this);

		// if we are in an alliance we increase their deaths
		if ($this->hasAlliance()) {
			$this->getAlliance()->incrementDeaths();
		}

		// record death stat
		$this->increaseHOF(1, ['Dying', 'Deaths'], HOF_PUBLIC);
		//record cost of ship lost
		$this->increaseHOF($this->getShip()->getCost(), ['Dying', 'Money', 'Cost Of Ships Lost'], HOF_PUBLIC);
		// reset turns since last death
		$this->setHOF(0, ['Movement', 'Turns Used', 'Since Last Death'], HOF_ALLIANCE);

		// Reset credits to starting amount + ship insurance
		$credits = $this->getGame()->getStartingCredits();
		$credits += IRound($this->getShip()->getCost() * self::SHIP_INSURANCE_FRACTION);
		$this->setCredits($credits);

		$this->setSectorID($this->getHome());
		$this->increaseDeaths(1);
		$this->setLandedOnPlanet(false);
		$this->setDead(true);
		$this->setNewbieWarning(true);
		$this->getShip()->getPod($this->hasNewbieStatus());
		$this->setNewbieTurns(NEWBIE_TURNS_ON_DEATH);
		$this->setUnderAttack(false);
	}

	/**
	 * @return array{DeadExp: int, KillerExp: int, KillerCredits: int}
	 */
	public function killPlayerByPlayer(self $killer): array {
		$return = [];
		$msg = $this->getBBLink();
		if ($this->hasAlliance()) {
			$msg .= ', a member of ' . $this->getAllianceBBLink() . ',';
		}
		if ($this->hasCustomShipName()) {
			$named_ship = strip_tags($this->getCustomShipName(), '<font><span><img>');
			$msg .= ' flying <span class="yellow">' . $named_ship . '</span>';
		}
		$msg .= ' was destroyed by ' . $killer->getBBLink();
		if ($killer->hasAlliance()) {
			$msg .= ', a member of ' . $killer->getAllianceBBLink() . ',';
		}
		if ($killer->hasCustomShipName()) {
			$named_ship = strip_tags($killer->getCustomShipName(), '<font><span><img>');
			$msg .= ' flying <span class="yellow">' . $named_ship . '</span>';
		}
		$msg .= ' in Sector&nbsp;' . Globals::getSectorBBLink($this->getSectorID());
		$this->getSector()->increaseBattles(1);
		$db = Database::getInstance();
		$db->insert('news', [
			'game_id' => $this->getGameID(),
			'time' => Epoch::time(),
			'news_message' => $msg,
			'killer_player_id' => $killer->getPlayerID(),
			'killer_alliance' => $killer->getAllianceID(),
			'dead_player_id' => $this->getPlayerID(),
			'dead_alliance' => $this->getAllianceID(),
		]);

		self::sendMessageFromFedClerk($this->getPlayerID(), 'You were <span class="red">DESTROYED</span> by ' . $killer->getBBLink() . ' in sector ' . Globals::getSectorBBLink($this->getSectorID()));
		self::sendMessageFromFedClerk($killer->getPlayerID(), 'You <span class="red">DESTROYED</span>&nbsp;' . $this->getBBLink() . ' in sector ' . Globals::getSectorBBLink($this->getSectorID()));

		// Dead player loses between 5% and 25% experience
		$expLossPercentage = 0.15 + 0.10 * ($this->getLevelID() - $killer->getLevelID()) / $this->getMaxLevel();
		$return['DeadExp'] = max(0, IFloor($this->getExperience() * $expLossPercentage));
		$expBeforeDeath = $this->getExperience();
		$this->decreaseExperience($return['DeadExp']);

		// Killer gains 50% of the lost exp
		$return['KillerExp'] = max(0, ICeil(0.5 * $return['DeadExp']));
		$killer->increaseExperience($return['KillerExp']);

		$return['KillerCredits'] = $this->getCredits();
		$killer->increaseCredits($return['KillerCredits']);

		// Process personal relation changes for killer
		$relations = Globals::getRaceRelations($this->getGameID(), $this->getRaceID());
		foreach ($relations as $raceID => $politicalRelations) {
			if ($raceID === $this->getRaceID() || $raceID === $killer->getRaceID()) {
				// killer and dead player's race reaction
				$relFactor = 0.04; // 0 to 20
			} else {
				// bystander race reactions
				$relFactor = 0.02; // 0 to 10
			}
			$killerRelChange = IRound(-$politicalRelations * $relFactor);
			if ($killerRelChange > 0) {
				$killer->increaseRelations($killerRelChange, $raceID);
			} else {
				$killer->decreaseRelations(-$killerRelChange, $raceID);
			}
		}

		// Process alignment change for killer
		$killerAlignChange = IRound(signed_sqrt(-$this->getAlignment() / 150)) * 20;
		if ($killerAlignChange > 0) {
			$killer->increaseAlignment($killerAlignChange);
		} else {
			$killer->decreaseAlignment(-$killerAlignChange);
		}

		// War setting gives them military pay
		$relation = $relations[$killer->getRaceID()];
		if ($relation <= RELATIONS_WAR) {
			$killer->increaseMilitaryPayment(-IFloor($relation * 100 * pow($return['KillerExp'] / 2, 0.25)));
		}

		//check for federal bounty being offered for current port raiders;
		$db->write('DELETE FROM player_attacks_port WHERE time < :bounty_time', [
			'bounty_time' => $db->escapeNumber(Epoch::time() - self::TIME_FOR_FEDERAL_BOUNTY_ON_PR),
		]);
		$query = 'SELECT 1
					FROM player_attacks_port
					JOIN port USING(game_id, sector_id)
					JOIN player USING(player_id)
					WHERE armour > 0 AND ' . self::SQL . ' LIMIT 1';
		$dbResult = $db->read($query, $this->SQLID);
		if ($dbResult->hasRecord()) {
			$bounty = IFloor(DEFEND_PORT_BOUNTY_PER_LEVEL * $this->getLevelID());
			$this->getActiveBounty(BountyType::HQ)->increaseCredits($bounty);
		}

		// Killer get marked as claimer of podded player's bounties even if they don't exist
		$this->setBountiesClaimable($killer);

		// If the alignment difference is greater than 200 then a bounty may be set
		$alignmentDiff = abs($this->getAlignment() - $killer->getAlignment());
		$bountyGainedByKiller = 0;
		if ($alignmentDiff >= 200) {
			// If the podded players alignment makes them deputy or member then set bounty
			$bountyType = match (true) {
				$this->hasGoodAlignment() => BountyType::HQ,
				$this->hasEvilAlignment() => BountyType::UG,
				default => null,
			};
			if ($bountyType !== null) {
				$bountyGainedByKiller = IFloor(pow($alignmentDiff, 2.56));
				$killer->getActiveBounty($bountyType)->increaseCredits($bountyGainedByKiller);
			}
		}

		$killingHof = ['Killing'];
		if ($this->isNPC()) {
			$killingHof[] = 'NPC';
		}
		$killer->increaseHOF($return['KillerExp'], [...$killingHof, 'Experience', 'Gained'], HOF_PUBLIC);
		$killer->increaseHOF($expBeforeDeath, [...$killingHof, 'Experience', 'Of Traders Killed'], HOF_PUBLIC);
		$killer->increaseHOF($return['DeadExp'], [...$killingHof, 'Experience', 'Lost By Traders Killed'], HOF_PUBLIC);

		$killer->increaseHOF($return['KillerCredits'], [...$killingHof, 'Money', 'Lost By Traders Killed'], HOF_PUBLIC);
		$killer->increaseHOF($return['KillerCredits'], [...$killingHof, 'Money', 'Gain'], HOF_PUBLIC);
		$killer->increaseHOF($this->getShip()->getCost(), [...$killingHof, 'Money', 'Cost Of Ships Killed'], HOF_PUBLIC);
		$killer->increaseHOF($bountyGainedByKiller, [...$killingHof, 'Money', 'Bounty Gained'], HOF_PUBLIC);

		if ($killerAlignChange > 0) {
			$killer->increaseHOF($killerAlignChange, [...$killingHof, 'Alignment', 'Gain'], HOF_PUBLIC);
		} else {
			$killer->increaseHOF(-$killerAlignChange, [...$killingHof, 'Alignment', 'Loss'], HOF_PUBLIC);
		}

		if ($this->isNPC()) {
			$killer->increaseHOF(1, ['Killing', 'NPC Kills'], HOF_PUBLIC);
		} elseif ($this->isNewbieCombatant($killer)) {
			$killer->increaseHOF(1, ['Killing', 'Newbie Kills'], HOF_PUBLIC);
		} else {
			$killer->increaseKills(1);
			$killer->increaseHOF(1, ['Killing', 'Kills'], HOF_PUBLIC);

			if ($killer->hasAlliance()) {
				$killer->getAlliance()->incrementKills();
			}

			// alliance vs. alliance stats
			$this->incrementAllianceVsDeaths($killer->getAllianceID());
		}

		$dyingHof = ['Dying', 'Players'];
		if ($killer->isNPC()) {
			$dyingHof[] = 'NPC';
		}
		$this->increaseHOF($bountyGainedByKiller, [...$dyingHof, 'Money', 'Bounty Gained By Killer'], HOF_PUBLIC);
		$this->increaseHOF($return['KillerExp'], [...$dyingHof, 'Experience', 'Gained By Killer'], HOF_PUBLIC);
		$this->increaseHOF($return['DeadExp'], [...$dyingHof, 'Experience', 'Lost'], HOF_PUBLIC);
		$this->increaseHOF($return['KillerCredits'], [...$dyingHof, 'Money Lost'], HOF_PUBLIC);
		$this->increaseHOF($this->getShip()->getCost(), [...$dyingHof, 'Money', 'Cost Of Ships Lost'], HOF_PUBLIC);
		$this->increaseHOF(1, [...$dyingHof, 'Deaths'], HOF_PUBLIC);
		$this->increaseHOF($return['DeadExp'], ['Dying', 'Experience', 'Lost'], HOF_PUBLIC);

		$this->killPlayer($this->getSectorID());
		return $return;
	}

	/**
	 * @return array{DeadExp: int, LostCredits: int}
	 */
	public function killPlayerByForces(Force $forces): array {
		$return = [];
		$owner = $forces->getOwner();
		// send a message to the person who died
		self::sendMessageFromFedClerk($owner->getPlayerID(), 'Your forces <span class="red">DESTROYED </span>' . $this->getBBLink() . ' in sector ' . Globals::getSectorBBLink($forces->getSectorID()));
		self::sendMessageFromFedClerk($this->getPlayerID(), 'You were <span class="red">DESTROYED</span> by ' . $owner->getBBLink() . '\'s forces in sector ' . Globals::getSectorBBLink($this->getSectorID()));

		$news_message = $this->getBBLink();
		if ($this->hasCustomShipName()) {
			$named_ship = strip_tags($this->getCustomShipName(), '<font><span><img>');
			$news_message .= ' flying <span class="yellow">' . $named_ship . '</span>';
		}
		$news_message .= ' was destroyed by ' . $owner->getBBLink() . '\'s forces in sector ' . Globals::getSectorBBLink($forces->getSectorID());
		// insert the news entry
		$db = Database::getInstance();
		$db->insert('news', [
			'game_id' => $this->getGameID(),
			'time' => Epoch::time(),
			'news_message' => $news_message,
			'killer_player_id' => $owner->getPlayerID(),
			'killer_alliance' => $owner->getAllianceID(),
			'dead_player_id' => $this->getPlayerID(),
			'dead_alliance' => $this->getAllianceID(),
		]);

		// Player loses 15% experience
		$expLossPercentage = .15;
		$return['DeadExp'] = IFloor($this->getExperience() * $expLossPercentage);
		$this->decreaseExperience($return['DeadExp']);

		$return['LostCredits'] = $this->getCredits();

		// alliance vs. alliance stats
		$this->incrementAllianceVsDeaths(ALLIANCE_VS_FORCES);
		$owner->incrementAllianceVsKills(ALLIANCE_VS_FORCES);

		$this->increaseHOF($return['DeadExp'], ['Dying', 'Experience', 'Lost'], HOF_PUBLIC);
		$this->increaseHOF($return['DeadExp'], ['Dying', 'Forces', 'Experience Lost'], HOF_PUBLIC);
		$this->increaseHOF($return['LostCredits'], ['Dying', 'Forces', 'Money Lost'], HOF_PUBLIC);
		$this->increaseHOF($this->getShip()->getCost(), ['Dying', 'Forces', 'Cost Of Ships Lost'], HOF_PUBLIC);
		$this->increaseHOF(1, ['Dying', 'Forces', 'Deaths'], HOF_PUBLIC);

		$this->killPlayer($forces->getSectorID());
		return $return;
	}

	/**
	 * @return array{DeadExp: int, LostCredits: int}
	 */
	public function killPlayerByPort(Port $port): array {
		$return = [];
		// send a message to the person who died
		self::sendMessageFromFedClerk($this->getPlayerID(), 'You were <span class="red">DESTROYED</span> by the defenses of ' . $port->getDisplayName());

		$news_message = $this->getBBLink();
		if ($this->hasCustomShipName()) {
			$named_ship = strip_tags($this->getCustomShipName(), '<font><span><img>');
			$news_message .= ' flying <span class="yellow">' . $named_ship . '</span>';
		}
		$news_message .= ' was destroyed while invading ' . $port->getDisplayName() . '.';
		// insert the news entry
		$db = Database::getInstance();
		$db->insert('news', [
			'game_id' => $this->getGameID(),
			'time' => Epoch::time(),
			'news_message' => $news_message,
			'killer_player_id' => PLAYER_ID_PORT,
			'dead_player_id' => $this->getPlayerID(),
			'dead_alliance' => $this->getAllianceID(),
		]);

		// Player loses between 15% and 20% experience
		$expLossPercentage = .20 - .05 * ($port->getLevel() - 1) / ($port->getMaxLevel() - 1);
		$return['DeadExp'] = max(0, IFloor($this->getExperience() * $expLossPercentage));
		$this->decreaseExperience($return['DeadExp']);

		$return['LostCredits'] = $this->getCredits();

		// alliance vs. alliance stats
		$this->incrementAllianceVsDeaths(ALLIANCE_VS_PORTS);

		$this->increaseHOF($return['DeadExp'], ['Dying', 'Experience', 'Lost'], HOF_PUBLIC);
		$this->increaseHOF($return['DeadExp'], ['Dying', 'Ports', 'Experience Lost'], HOF_PUBLIC);
		$this->increaseHOF($return['LostCredits'], ['Dying', 'Ports', 'Money Lost'], HOF_PUBLIC);
		$this->increaseHOF($this->getShip()->getCost(), ['Dying', 'Ports', 'Cost Of Ships Lost'], HOF_PUBLIC);
		$this->increaseHOF(1, ['Dying', 'Ports', 'Deaths'], HOF_PUBLIC);

		$this->killPlayer($port->getSectorID());
		return $return;
	}

	/**
	 * @return array{DeadExp: int, LostCredits: int}
	 */
	public function killPlayerByPlanet(Planet $planet): array {
		$return = [];
		// send a message to the person who died
		$planetOwner = $planet->getOwner();
		self::sendMessageFromFedClerk($planetOwner->getPlayerID(), 'Your planet <span class="red">DESTROYED</span>&nbsp;' . $this->getBBLink() . ' in sector ' . Globals::getSectorBBLink($planet->getSectorID()));
		self::sendMessageFromFedClerk($this->getPlayerID(), 'You were <span class="red">DESTROYED</span> by the planetary defenses of ' . $planet->getCombatName());

		$news_message = $this->getBBLink();
		if ($this->hasCustomShipName()) {
			$named_ship = strip_tags($this->getCustomShipName(), '<font><span><img>');
			$news_message .= ' flying <span class="yellow">' . $named_ship . '</span>';
		}
		$news_message .= ' was destroyed by ' . $planet->getCombatName() . '\'s planetary defenses in sector ' . Globals::getSectorBBLink($planet->getSectorID()) . '.';
		// insert the news entry
		$db = Database::getInstance();
		$db->insert('news', [
			'game_id' => $this->getGameID(),
			'time' => Epoch::time(),
			'news_message' => $news_message,
			'killer_player_id' => $planetOwner->getPlayerID(),
			'killer_alliance' => $planetOwner->getAllianceID(),
			'dead_player_id' => $this->getPlayerID(),
			'dead_alliance' => $this->getAllianceID(),
		]);

		// Player loses between 15% and 20% experience
		$expLossPercentage = .20 - .05 * $planet->getLevel() / $planet->getMaxLevel();
		$return['DeadExp'] = max(0, IFloor($this->getExperience() * $expLossPercentage));
		$this->decreaseExperience($return['DeadExp']);

		$return['LostCredits'] = $this->getCredits();

		// alliance vs. alliance stats
		$this->incrementAllianceVsDeaths(ALLIANCE_VS_PLANETS);
		$planetOwner->incrementAllianceVsKills(ALLIANCE_VS_PLANETS);

		$this->increaseHOF($return['DeadExp'], ['Dying', 'Experience', 'Lost'], HOF_PUBLIC);
		$this->increaseHOF($return['DeadExp'], ['Dying', 'Planets', 'Experience Lost'], HOF_PUBLIC);
		$this->increaseHOF($return['LostCredits'], ['Dying', 'Planets', 'Money Lost'], HOF_PUBLIC);
		$this->increaseHOF($this->getShip()->getCost(), ['Dying', 'Planets', 'Cost Of Ships Lost'], HOF_PUBLIC);
		$this->increaseHOF(1, ['Dying', 'Planets', 'Deaths'], HOF_PUBLIC);

		$this->killPlayer($planet->getSectorID());
		return $return;
	}

	public function incrementAllianceVsKills(int $otherID): void {
		$db = Database::getInstance();
		$db->write('INSERT INTO alliance_vs_alliance (game_id, alliance_id_1, alliance_id_2, kills) VALUES (:game_id, :alliance_id_1, :alliance_id_2, :kills) ON DUPLICATE KEY UPDATE kills = kills + 1', [
			'game_id' => $this->getGameID(),
			'alliance_id_1' => $this->getAllianceID(),
			'alliance_id_2' => $otherID,
			'kills' => 1,
		]);
	}

	public function incrementAllianceVsDeaths(int $otherID): void {
		$db = Database::getInstance();
		$db->write('INSERT INTO alliance_vs_alliance (game_id, alliance_id_1, alliance_id_2, kills) VALUES (:game_id, :alliance_id_1, :alliance_id_2, :kills) ON DUPLICATE KEY UPDATE kills = kills + 1', [
			'game_id' => $this->getGameID(),
			'alliance_id_1' => $otherID,
			'alliance_id_2' => $this->getAllianceID(),
			'kills' => 1,
		]);
	}

	public function getTurnsLevel(): TurnsLevel {
		return match (true) {
			$this->getTurns() === 0 => TurnsLevel::None,
			$this->getTurns() <= 25 => TurnsLevel::Low,
			$this->getTurns() <= 75 => TurnsLevel::Medium,
			default => TurnsLevel::High,
		};
	}

	/**
	 * Return the turns at the last access time.
	 */
	public function getTurns(): int {
		return $this->turns;
	}

	public function hasTurns(): bool {
		return $this->turns > 0;
	}

	public function getMaxTurns(): int {
		return $this->getGame()->getMaxTurns();
	}

	public function setTurns(int $turns): void {
		if ($this->turns === $turns) {
			return;
		}
		// Make sure turns are in range [0, MaxTurns]
		$this->turns = max(0, min($turns, $this->getMaxTurns()));
		$this->hasChanged = true;
	}

	public function takeTurns(int $take, int $takeNewbie = 0): void {
		if ($take < 0 || $takeNewbie < 0) {
			throw new Exception('Trying to take negative turns.');
		}
		// Only take up to as many newbie turns as we have remaining
		$takeNewbie = min($this->getNewbieTurns(), $takeNewbie);

		// Turns can't go below 0, but we can delay the next turn update
		$newTurns = $this->getTurns() - $take;
		if ($newTurns < 0) {
			$this->setLastTurnUpdateFromTurnsChange(-$newTurns);
		}

		$this->setTurns($newTurns);
		$this->setNewbieTurns($this->getNewbieTurns() - $takeNewbie);
		$this->increaseHOF($take, ['Movement', 'Turns Used', 'Since Last Death'], HOF_ALLIANCE);
		$this->increaseHOF($take, ['Movement', 'Turns Used', 'Total'], HOF_ALLIANCE);
		$this->increaseHOF($takeNewbie, ['Movement', 'Turns Used', 'Newbie'], HOF_ALLIANCE);

		// Player has taken an action
		$this->setLastActive(Epoch::time());
		$this->updateLastCPLAction();
	}

	public function giveTurns(int $give, int $giveNewbie = 0): void {
		if ($give < 0 || $giveNewbie < 0) {
			throw new Exception('Trying to give negative turns.');
		}
		$this->setTurns($this->getTurns() + $give);
		$this->setNewbieTurns($this->getNewbieTurns() + $giveNewbie);
	}

	/**
	 * Calculate the time in seconds between the given time and when the
	 * player will be at max turns.
	 */
	public function getTimeUntilMaxTurns(int $time, bool $forceUpdate = false): int {
		$timeDiff = $time - $this->getLastTurnUpdate();
		$turnsDiff = $this->getMaxTurns() - $this->getTurns();
		$ship = $this->getShip($forceUpdate);
		$maxTurnsTime = ICeil(($turnsDiff * 3600 / $ship->getRealSpeed())) - $timeDiff;
		// If already at max turns, return 0
		return max(0, $maxTurnsTime);
	}

	/**
	 * Calculate the time in seconds until the next turn is awarded.
	 */
	public function getTimeUntilNextTurn(): int {
		$secondsSinceUpdate = Epoch::time() - $this->getLastTurnUpdate();
		$secondsPerTurn = 3600 / $this->getShip()->getRealSpeed();
		$secondsDiff = $secondsPerTurn - $secondsSinceUpdate;
		// Handle the case where we're in turn debt
		if ($secondsSinceUpdate <= 0) {
			return ICeil($secondsDiff);
		}
		// Normal case, next turn comes within one $secondsPerTurn increment
		return ICeil(fmod(abs($secondsDiff), $secondsPerTurn));
	}

	/**
	 * Grant the player their starting turns.
	 */
	public function giveStartingTurns(): void {
		$startTurns = IFloor($this->getShip()->getRealSpeed() * $this->getGame()->getStartTurnHours());
		$this->giveTurns($startTurns);
		$this->setLastTurnUpdate($this->getGame()->getStartTime());
	}

	// Turns only update when player is active.
	// Calculate turns gained between given time and the last turn update
	public function getTurnsGained(int $time, bool $forceUpdate = false): int {
		$timeDiff = $time - $this->getLastTurnUpdate();
		$ship = $this->getShip($forceUpdate);
		return IFloor($timeDiff * $ship->getRealSpeed() / 3600);
	}

	/**
	 * Get expected number of turns at a given time.
	 */
	public function getTurnsAtTime(int $time, bool $forceUpdate = false): int {
		return min(
			$this->getTurns() + $this->getTurnsGained($time, $forceUpdate),
			$this->getMaxTurns(),
		);
	}

	public function updateTurns(): void {
		// is account validated?
		if (!$this->getAccount()->isValidated()) {
			return;
		}

		// how many turns would he get right now?
		$extraTurns = $this->getTurnsGained(Epoch::time());

		// do we have at least one turn to give?
		if ($extraTurns > 0) {
			// recalc the time to avoid rounding errors
			$this->setLastTurnUpdateFromTurnsChange($extraTurns);
			$this->giveTurns($extraTurns);
		}
	}

	/**
	 * Set the new lastTurnUpdate time corresponding to a given change in turns.
	 */
	protected function setLastTurnUpdateFromTurnsChange(int $turns): void {
		$newLastTurnUpdate = $this->getLastTurnUpdate() + ICeil($turns * 3600 / $this->getShip()->getRealSpeed());
		$this->setLastTurnUpdate($newLastTurnUpdate);
	}

	public function getLastTurnUpdate(): int {
		return $this->lastTurnUpdate;
	}

	public function setLastTurnUpdate(int $time): void {
		if ($this->lastTurnUpdate === $time) {
			return;
		}
		$this->lastTurnUpdate = $time;
		$this->hasChanged = true;
	}

	public function getLastActive(): int {
		return $this->lastActive;
	}

	public function setLastActive(int $lastActive): void {
		if ($this->lastActive === $lastActive) {
			return;
		}
		$this->lastActive = $lastActive;
		$this->hasChanged = true;
	}

	public function getLastCPLAction(): int {
		return $this->lastCPLAction;
	}

	public function setLastCPLAction(int $time): void {
		if ($this->lastCPLAction === $time) {
			return;
		}
		$this->lastCPLAction = $time;
		$this->hasChanged = true;
	}

	public function updateLastCPLAction(): void {
		$this->setLastCPLAction(Epoch::time());
	}

	public function setNewbieWarning(bool $bool): void {
		if ($this->newbieWarning === $bool) {
			return;
		}
		$this->newbieWarning = $bool;
		$this->hasChanged = true;
	}

	public function getNewbieWarning(): bool {
		return $this->newbieWarning;
	}

	public function isDisplayMissions(): bool {
		return $this->displayMissions;
	}

	public function setDisplayMissions(bool $bool): void {
		if ($this->displayMissions === $bool) {
			return;
		}
		$this->displayMissions = $bool;
		$this->hasChanged = true;
	}

	/**
	 * @return array<int, MissionState>
	 */
	public function getActiveMissionStates(): array {
		$missionStates = MissionState::getPlayerMissionStates($this);
		foreach ($missionStates as $missionID => $missionState) {
			if ($missionState->isComplete()) {
				unset($missionStates[$missionID]);
			}
		}
		return $missionStates;
	}

	protected function getMissionState(int $missionID): ?MissionState {
		$missionStates = MissionState::getPlayerMissionStates($this);
		return $missionStates[$missionID] ?? null;
	}

	protected function hasMission(int $missionID): bool {
		return $this->getMissionState($missionID) !== null;
	}

	public function addMission(Mission $mission): MissionState {
		return MissionState::addPlayerMission($this, $mission);
	}

	/**
	 * Declining a mission will permanently hide it from the player
	 * by adding it in its completed state.
	 */
	public function declineMission(Mission $mission): void {
		$this->addMission($mission)->markComplete();
	}

	/**
	 * @return array<int, Mission>
	 */
	public function getAvailableMissions(): array {
		$availableMissions = [];
		foreach (Mission::MISSIONS as $missionID => $missionType) {
			if ($this->hasMission($missionID)) {
				continue;
			}
			if ($missionType::isAvailableToPlayer($this)) {
				try {
					$availableMissions[$missionID] = new $missionType($this);
				} catch (MissionNotPossible) {
					// Skip impossible mission. Note that if a mission will
					// never be able to be completed (e.g. due to location not
					// in the game), then we could consider declining the
					// mission so that we don't keep trying to construct it.
					// Though it might be hard to distinguish between permanent
					// and temporary blocking conditions.
				}
			}
		}
		return $availableMissions;
	}

	/**
	 * Log a player action in the current sector to the admin log console.
	 */
	public function log(int $log_type_id, string $msg): void {
		$this->getAccount()->log($log_type_id, $msg, $this->getSectorID());
	}

	/**
	 * Check if a taken action satisfies any active mission requirements.
	 */
	public function actionTaken(MissionAction $action): void {
		foreach ($this->getActiveMissionStates() as $missionState) {
			$missionState->checkAction($action);
		}
	}

	/**
	 * @param array<self> $otherPlayerArray
	 */
	public function canSeeAny(array $otherPlayerArray): bool {
		return array_any($otherPlayerArray, fn($otherPlayer) => $this->canSee($otherPlayer));
	}

	public function canSee(self $otherPlayer): bool {
		if (!$otherPlayer->getShip()->isCloaked()) {
			return true;
		}
		if ($this->sameAlliance($otherPlayer)) {
			return true;
		}
		if ($this->getExperience() >= $otherPlayer->getExperience()) {
			return true;
		}
		return false;
	}

	public function equals(self $otherPlayer): bool {
		return $this->getPlayerID() === $otherPlayer->getPlayerID();
	}

	public function sameAlliance(self $otherPlayer): bool {
		return $this->equals($otherPlayer) || ($this->getGameID() === $otherPlayer->getGameID() && $this->hasAlliance() && $this->getAllianceID() === $otherPlayer->getAllianceID());
	}

	public function sharedForceAlliance(self $otherPlayer): bool {
		return $this->sameAlliance($otherPlayer);
	}

	public function forceNAPAlliance(self $otherPlayer): bool {
		return $this->sameAlliance($otherPlayer);
	}

	public function planetNAPAlliance(self $otherPlayer): bool {
		return $this->sameAlliance($otherPlayer);
	}

	public function traderNAPAlliance(self $otherPlayer): bool {
		return $this->sameAlliance($otherPlayer);
	}

	public function traderMAPAlliance(self $otherPlayer): bool {
		return $this->traderAttackTraderAlliance($otherPlayer) && $this->traderDefendTraderAlliance($otherPlayer);
	}

	public function traderAttackTraderAlliance(self $otherPlayer): bool {
		return $this->sameAlliance($otherPlayer);
	}

	public function traderDefendTraderAlliance(self $otherPlayer): bool {
		return $this->sameAlliance($otherPlayer);
	}

	public function traderAttackForceAlliance(self $otherPlayer): bool {
		return $this->sameAlliance($otherPlayer);
	}

	public function traderAttackPortAlliance(self $otherPlayer): bool {
		return $this->sameAlliance($otherPlayer);
	}

	public function traderAttackPlanetAlliance(self $otherPlayer): bool {
		return $this->sameAlliance($otherPlayer);
	}

	public function meetsAlignmentRestriction(int $restriction): bool {
		if ($restriction < 0) {
			return $this->getAlignment() <= $restriction;
		}
		if ($restriction > 0) {
			return $this->getAlignment() >= $restriction;
		}
		return true;
	}

	/**
	 * Get an array of goods that are visible to the player
	 *
	 * @return array<int, TradeGood>
	 */
	public function getVisibleGoods(): array {
		$visibleGoods = [];
		foreach (TradeGood::getAll() as $goodID => $good) {
			if ($this->meetsAlignmentRestriction($good->alignRestriction)) {
				$visibleGoods[$goodID] = $good;
			}
		}
		return $visibleGoods;
	}

	/**
	 * Returns an array of all unvisited sectors.
	 *
	 * @return array<int>
	 */
	public function getUnvisitedSectors(): array {
		if (!isset($this->unvisitedSectors)) {
			$this->unvisitedSectors = [];
			// Note that this table actually has entries for the *unvisited* sectors!
			$db = Database::getInstance();
			$dbResult = $db->select('player_visited_sector', $this->SQLID, ['sector_id']);
			foreach ($dbResult->records() as $dbRecord) {
				$this->unvisitedSectors[] = $dbRecord->getInt('sector_id');
			}
		}
		return $this->unvisitedSectors;
	}

	/**
	 * Check if player has visited the input sector.
	 * Note that this populates the list of *all* unvisited sectors!
	 */
	public function hasVisitedSector(int $sectorID): bool {
		return !in_array($sectorID, $this->getUnvisitedSectors(), true);
	}

	public function getLeaveNewbieProtectionHREF(): string {
		return new NewbieLeaveProcessor()->href();
	}

	public function getExamineTraderHREF(self $viewer): string {
		if ($viewer->traderMAPAlliance($this)) {
			return new ExamineFriendlyTrader($this->getPlayerID())->href();
		}
		return new ExamineTrader($this->getPlayerID())->href();
	}

	public function getAttackTraderHREF(): string {
		return Globals::getAttackTraderHREF($this->getPlayerID());
	}

	public function getPlanetKickHREF(): string {
		return new KickProcessor($this->getPlayerID())->href();
	}

	public function getTraderSearchHREF(): string {
		return new SearchForTraderResult($this->getPlayerNumber())->href();
	}

	public function getAllianceRosterHREF(): string {
		return Globals::getAllianceRosterHREF($this->getAllianceID());
	}

	public function getToggleWeaponHidingHREF(bool $ajax = false): string {
		$page = new WeaponDisplayToggleProcessor();
		$page->allowAjax = $ajax;
		return $page->href();
	}

	public function getPersonalHofHREF(): string {
		return new HallOfFamePersonal($this->getAccountID(), $this->getGameID())->href();
	}

	public function isDisplayWeapons(): bool {
		return $this->displayWeapons;
	}

	/**
	 * Should weapons be displayed in the right panel?
	 * This updates the player database directly because it is used with AJAX,
	 * which does not acquire a sector lock.
	 */
	public function setDisplayWeapons(bool $bool): void {
		if ($this->displayWeapons === $bool) {
			return;
		}
		$this->displayWeapons = $bool;
		$db = Database::getInstance();
		$db->update(
			'player',
			['display_weapons' => $db->escapeBoolean($this->displayWeapons)],
			$this->SQLID,
		);
	}

	public function update(): void {
		$this->save();
	}

	public function save(): void {
		if ($this->hasChanged === true) {
			$db = Database::getInstance();
			$db->update(
				'player',
				[
					'player_name' => $this->playerName,
					'player_id' => $this->playerID,
					'sector_id' => $this->sectorID,
					'last_sector_id' => $this->lastSectorID,
					'turns' => $this->turns,
					'last_turn_update' => $this->lastTurnUpdate,
					'newbie_turns' => $this->newbieTurns,
					'last_news_update' => $this->lastNewsUpdate,
					'dead' => $db->escapeBoolean($this->dead),
					'newbie_status' => $db->escapeBoolean($this->newbieStatus),
					'land_on_planet' => $db->escapeBoolean($this->landedOnPlanet),
					'last_active' => $this->lastActive,
					'last_cpl_action' => $this->lastCPLAction,
					'race_id' => $this->raceID,
					'credits' => $this->credits,
					'experience' => $this->experience,
					'alignment' => $this->alignment,
					'military_payment' => $this->militaryPayment,
					'alliance_id' => $this->allianceID,
					'alliance_join' => $this->allianceJoinable,
					'ship_type_id' => $this->shipID,
					'kills' => $this->kills,
					'deaths' => $this->deaths,
					'assists' => $this->assists,
					'last_port' => $this->lastPort,
					'bank' => $this->bank,
					'zoom' => $this->zoom,
					'display_missions' => $db->escapeBoolean($this->displayMissions),
					'force_drop_messages' => $db->escapeBoolean($this->forceDropMessages),
					'group_scout_messages' => $this->scoutMessageGroupType->value,
					'ignore_globals' => $db->escapeBoolean($this->ignoreGlobals),
					'newbie_warning' => $db->escapeBoolean($this->newbieWarning),
					'name_changed' => $db->escapeBoolean($this->nameChanged),
					'race_changed' => $db->escapeBoolean($this->raceChanged),
					'combat_drones_kamikaze_on_mines' => $db->escapeBoolean($this->combatDronesKamikazeOnMines),
					'under_attack' => $db->escapeBoolean($this->underAttack),
				],
				$this->SQLID,
			);
			$this->hasChanged = false;
		}
		$bounties = $this->bounties ?? []; // no need to fetch if unset
		foreach ($bounties as $bounty) {
			$bounty->update();
		}
		$this->saveHOF();
	}

	public function saveHOF(): void {
		$db = Database::getInstance();
		foreach (array_keys(self::$hasHOFVisChanged) as $hofType) {
			$db->replace('hof_visibility', [
				'type' => $hofType,
				'visibility' => self::$HOFVis[$hofType],
			]);
			unset(self::$hasHOFVisChanged[$hofType]);
		}

		foreach ($this->hasHOFChanged as $hofType => $changeType) {
			$amount = $this->HOF[$hofType];
			if ($changeType === self::HOF_NEW) {
				$db->insert('player_hof', [
					...$this->SQLID,
					'game_id' => $this->gameID,
					'type' => $hofType,
					'amount' => $amount,
				]);
			} elseif ($changeType === self::HOF_CHANGED) {
				$db->update(
					'player_hof',
					['amount' => $amount],
					[
						...$this->SQLID,
						'type' => $hofType,
					],
				);
			}
			unset($this->hasHOFChanged[$hofType]);
		}
	}

}
