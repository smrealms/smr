<?php declare(strict_types=1);

namespace Smr;

use Exception;
use Smr\Exceptions\AllianceNotFound;
use Smr\Exceptions\UserError;
use Smr\Npc\NpcRaiders;

class Alliance {

	/** @var array<int, array<int, self>> */
	protected static array $CACHE_ALLIANCES = [];

	public const string SQL = 'alliance_id = :alliance_id AND game_id = :game_id';
	/** @var array{alliance_id: int, game_id: int} */
	public readonly array $SQLID;

	protected string $allianceName;
	protected ?string $description;
	protected string $password;
	protected bool $recruiting;
	protected int $leaderPlayerID;
	protected int $bank;
	protected int $kills;
	protected int $deaths;
	protected string $motd;
	protected string $imgSrc;
	protected ?string $discordServer;
	protected ?string $discordChannel;
	protected string $ircChannel;
	protected int $flagshipPlayerID;

	/** @var array<int> */
	protected array $seedlist;

	// Recruit type constants
	public const string RECRUIT_OPEN = 'open';
	public const string RECRUIT_CLOSED = 'closed';
	public const string RECRUIT_PASSWORD = 'password';

	// Database constraints
	public const int MAXLENGTH_NAME = 36; // varchar(36)
	public const int MAXLENGTH_DESCRIPTION = 255; // varchar(255)

	public static function clearCache(): void {
		self::$CACHE_ALLIANCES = [];
	}

	public static function getAlliance(int $allianceID, int $gameID, bool $forceUpdate = false, ?DatabaseRecord $dbRecord = null): self {
		if ($forceUpdate || !isset(self::$CACHE_ALLIANCES[$gameID][$allianceID])) {
			self::$CACHE_ALLIANCES[$gameID][$allianceID] = new self($allianceID, $gameID, $dbRecord);
		}
		return self::$CACHE_ALLIANCES[$gameID][$allianceID];
	}

	public static function getAllianceByDiscordChannel(string $channel, bool $forceUpdate = false): self {
		$db = Database::getInstance();
		$dbResult = $db->read('SELECT alliance.* FROM alliance JOIN game USING(game_id) WHERE discord_channel = :discord_channel AND game.end_time > :now ORDER BY game_id DESC LIMIT 1', [
			'discord_channel' => $db->escapeString($channel),
			'now' => $db->escapeNumber(time()),
		]);
		if ($dbResult->hasRecord()) {
			$dbRecord = $dbResult->record();
			return self::getAlliance($dbRecord->getInt('alliance_id'), $dbRecord->getInt('game_id'), $forceUpdate, $dbRecord);
		}
		throw new AllianceNotFound('Alliance Discord Channel not found');
	}

	public static function getAllianceByIrcChannel(string $channel, bool $forceUpdate = false): self {
		$db = Database::getInstance();
		$dbResult = $db->select('irc_alliance_has_channel', ['channel' => $channel], ['alliance_id', 'game_id']);
		if ($dbResult->hasRecord()) {
			$dbRecord = $dbResult->record();
			return self::getAlliance($dbRecord->getInt('alliance_id'), $dbRecord->getInt('game_id'), $forceUpdate);
		}
		throw new AllianceNotFound('Alliance IRC Channel not found');
	}

	public static function getAllianceByName(string $name, int $gameID, bool $forceUpdate = false): self {
		$db = Database::getInstance();
		$dbResult = $db->select('alliance', [
			'alliance_name' => $name,
			'game_id' => $gameID,
		]);
		if ($dbResult->hasRecord()) {
			$dbRecord = $dbResult->record();
			return self::getAlliance($dbRecord->getInt('alliance_id'), $gameID, $forceUpdate, $dbRecord);
		}
		throw new AllianceNotFound('Alliance name not found');
	}

	protected function __construct(
		protected readonly int $allianceID,
		protected readonly int $gameID,
		?DatabaseRecord $dbRecord = null,
	) {
		$db = Database::getInstance();
		$this->SQLID = [
			'alliance_id' => $db->escapeNumber($allianceID),
			'game_id' => $db->escapeNumber($gameID),
		];

		if ($dbRecord === null) {
			$dbResult = $db->select('alliance', $this->SQLID);
			if ($dbResult->hasRecord()) {
				$dbRecord = $dbResult->record();
			}
		}
		if ($dbRecord === null) {
			throw new AllianceNotFound('Invalid allianceID: ' . $allianceID . ' OR gameID: ' . $gameID);
		}

		$this->allianceName = $dbRecord->getString('alliance_name');
		$this->password = $dbRecord->getString('alliance_password');
		$this->recruiting = $dbRecord->getBoolean('recruiting');
		$this->description = $dbRecord->getNullableString('alliance_description');
		$this->leaderPlayerID = $dbRecord->getInt('leader_player_id');
		$this->bank = $dbRecord->getInt('alliance_account');
		$this->kills = $dbRecord->getInt('alliance_kills');
		$this->deaths = $dbRecord->getInt('alliance_deaths');
		$this->motd = $dbRecord->getString('mod');
		$this->imgSrc = $dbRecord->getString('img_src');
		$this->discordServer = $dbRecord->getNullableString('discord_server');
		$this->discordChannel = $dbRecord->getNullableString('discord_channel');
		$this->flagshipPlayerID = $dbRecord->getInt('flagship_player_id');
	}

	/**
	 * Create an alliance and return the new object.
	 * Starts alliance with "closed" recruitment (for safety).
	 */
	public static function createAlliance(int $gameID, string $name, bool $allowReserved = false): self {
		$db = Database::getInstance();
		$allianceID = $db->transaction(function() use ($allowReserved, $db, $gameID, $name): int {
			// Get the next available alliance ID
			$dbResult = $db->select(
				table: 'alliance',
				criteria: ['game_id' => $gameID],
				returnColumns: ['alliance_id'],
				orderBy: ['alliance_id'],
				order: ['DESC'],
				limit: 1,
				lock: RowLockMode::Update,
			);
			$allianceID = $dbResult->hasRecord()
				? $dbResult->record()->getInt('alliance_id') + 1 : 1;

			// check if the alliance name already exists
			try {
				self::getAllianceByName($name, $gameID);
				throw new UserError('That alliance name already exists.');
			} catch (AllianceNotFound) {
				// alliance with this name does not yet exist
			}

			$reserved = [
				NHA_ALLIANCE_NAME,
				NPC_FOR_HIRE_ALLIANCE_NAME,
			];
			if (!$allowReserved && in_array(trim($name), $reserved, true)) {
				throw new UserError('That alliance name is reserved.');
			}

			// actually create the alliance here
			$db->insert('alliance', [
				'alliance_id' => $allianceID,
				'game_id' => $gameID,
				'alliance_name' => $name,
				'alliance_password' => '',
				'recruiting' => $db->escapeBoolean(false),
				'`mod`' => '', // text columns can't have default values
			]);
			return $allianceID;
		});

		return self::getAlliance($allianceID, $gameID);
	}

	/**
	 * Returns true if the alliance is the Newbie Help Alliance.
	 */
	public function isNHA(): bool {
		return $this->allianceName === NHA_ALLIANCE_NAME;
	}

	/**
	 * Returns true if the alliance is the NPC-For-Hire alliance.
	 */
	public function isNpcForHire(): bool {
		return $this->allianceName === NPC_FOR_HIRE_ALLIANCE_NAME;
	}

	public function getAllianceID(): int {
		return $this->allianceID;
	}

	public function getAllianceBBLink(): string {
		return '[alliance=' . $this->allianceID . ']';
	}

	public function getAllianceDisplayName(bool $linked = false, bool $includeAllianceID = false): string {
		$name = htmlentities($this->allianceName);
		if ($includeAllianceID) {
			$name .= ' (' . $this->allianceID . ')';
		}
		if ($linked === true && !$this->hasDisbanded()) {
			return create_link(Globals::getAllianceRosterHREF($this->getAllianceID()), $name);
		}
		return $name;
	}

	/**
	 * Returns the alliance name.
	 * Use getAllianceDisplayName for an HTML-safe version.
	 */
	public function getAllianceName(): string {
		return $this->allianceName;
	}

	public function getGameID(): int {
		return $this->gameID;
	}

	public function getGame(): Game {
		return Game::getGame($this->gameID);
	}

	public function hasDisbanded(): bool {
		return !$this->hasLeader();
	}

	public function hasLeader(): bool {
		return $this->getLeaderPlayerID() !== 0;
	}

	public function getLeaderPlayerID(): int {
		return $this->leaderPlayerID;
	}

	public function getLeader(): Player {
		return Player::getPlayer($this->getLeaderPlayerID());
	}

	public function setLeaderPlayerID(int $leaderPlayerID): void {
		$this->leaderPlayerID = $leaderPlayerID;
	}

	public function getDiscordServer(): ?string {
		return $this->discordServer;
	}

	public function setDiscordServer(?string $serverId): void {
		$this->discordServer = $serverId;
	}

	public function getDiscordChannel(): ?string {
		return $this->discordChannel;
	}

	public function setDiscordChannel(?string $channelId): void {
		$this->discordChannel = $channelId;
	}

	public function getIrcChannel(): string {
		if (!isset($this->ircChannel)) {
			$db = Database::getInstance();
			$dbResult = $db->select('irc_alliance_has_channel', $this->SQLID, ['channel']);
			if ($dbResult->hasRecord()) {
				$this->ircChannel = $dbResult->record()->getString('channel');
			} else {
				$this->ircChannel = '';
			}
		}
		return $this->ircChannel;
	}

	public function setIrcChannel(string $ircChannel): void {
		$this->getIrcChannel(); // to populate the class attribute
		if ($this->ircChannel === $ircChannel) {
			return;
		}
		$db = Database::getInstance();
		if (strlen($ircChannel) > 0 && $ircChannel !== '#') {
			if ($ircChannel[0] !== '#') {
				$ircChannel = '#' . $ircChannel;
			}
			if ($ircChannel === '#smr' || $ircChannel === '#smr-bar') {
				throw new UserError('Please enter a valid irc channel for your alliance.');
			}

			$db->replace('irc_alliance_has_channel', [
				'channel' => $ircChannel,
				'alliance_id' => $this->getAllianceID(),
				'game_id' => $this->getGameID(),
			]);
		} else {
			$db->delete('irc_alliance_has_channel', $this->SQLID);
		}
		$this->ircChannel = $ircChannel;
	}

	public function hasImageURL(): bool {
		return $this->imgSrc !== '';
	}

	public function getImageURL(): string {
		return $this->imgSrc;
	}

	public function setImageURL(string $url): void {
		$this->imgSrc = $url;
	}

	/**
	 * Get the total credits in the alliance bank account.
	 */
	public function getBank(): int {
		return $this->bank;
	}

	/**
	 * Increases alliance bank account up to the maximum allowed credits.
	 * Returns the amount that was actually added to handle overflow.
	 */
	public function increaseBank(int $credits): int {
		$newTotal = min($this->bank + $credits, MAX_MONEY);
		$actualAdded = $newTotal - $this->bank;
		$this->updateBank($actualAdded);
		return $actualAdded;
	}

	public function decreaseBank(int $credits): void {
		if (!$this->tryDecreaseBank($credits)) {
			throw new Exception('Do not allow negative credits');
		}
	}

	public function tryDecreaseBank(int $credits): bool {
		if ($credits < 0) {
			throw new Exception('Alliance debit must be nonnegative');
		}
		if ($credits === 0) {
			return true;
		}
		$db = Database::getInstance();
		$affected = $db->write('UPDATE alliance
			SET alliance_account = alliance_account - :credits
			WHERE ' . self::SQL . ' AND alliance_account >= :credits', [
			...$this->SQLID,
			'credits' => $credits,
		]);
		if ($affected === 0) {
			return false;
		}
		$this->bank = $db->select('alliance', $this->SQLID, ['alliance_account'])
			->record()->getInt('alliance_account');
		return true;
	}

	private function updateBank(int $creditChange): void {
		// Write immediately to avoid race conditions
		$db = Database::getInstance();
		$db->write('UPDATE alliance
			SET alliance_account = alliance_account + :credit_change
			WHERE ' . self::SQL, [
			...$this->SQLID,
			'credit_change' => $creditChange,
		]);
		$this->bank += $creditChange;
	}

	/**
	 * Get (HTML-safe) alliance Message of the Day for display.
	 */
	public function getMotD(): string {
		return htmlentities($this->motd);
	}

	public function setMotD(string $motd): void {
		$this->motd = $motd;
	}

	public function getPassword(): string {
		return $this->password;
	}

	public function hasPassword(): bool {
		return $this->password !== '';
	}

	public function isRecruiting(): bool {
		return $this->recruiting;
	}

	/**
	 * Set the password and recruiting attributes.
	 * The input $password is ignored except for the "password" $type.
	 */
	public function setRecruitType(string $type, string $password): void {
		if ($type === self::RECRUIT_CLOSED) {
			$this->recruiting = false;
			$this->password = '';
		} elseif ($type === self::RECRUIT_OPEN) {
			$this->recruiting = true;
			$this->password = '';
		} elseif ($type === self::RECRUIT_PASSWORD) {
			if ($password === '') {
				throw new Exception('Password must not be empty here');
			}
			$this->recruiting = true;
			$this->password = $password;
		} else {
			throw new Exception('Unknown recruit type: ' . $type);
		}
	}

	public function getRecruitType(): string {
		return match (true) {
			!$this->isRecruiting() => self::RECRUIT_CLOSED,
			!$this->hasPassword() => self::RECRUIT_OPEN,
			default => self::RECRUIT_PASSWORD,
		};
	}

	/**
	 * List of all recruitment types and their descriptions.
	 * Do not change the order of elements in the list!
	 *
	 * @return array<string, string>
	 */
	public static function allRecruitTypes(): array {
		// The first type is the default option when creating new alliances
		return [
			self::RECRUIT_PASSWORD => 'Players can join by password or invitation',
			self::RECRUIT_CLOSED => 'Players can join by invitation only',
			self::RECRUIT_OPEN => 'Anyone can join (no password needed)',
		];
	}

	public function getKills(): int {
		return $this->kills;
	}

	public function incrementKills(): void {
		// Write immediately to avoid race conditions
		$db = Database::getInstance();
		$db->write(
			'UPDATE alliance SET alliance_kills = alliance_kills + 1 WHERE ' . self::SQL,
			$this->SQLID,
		);
		$this->kills++;
	}

	public function getDeaths(): int {
		return $this->deaths;
	}

	public function incrementDeaths(): void {
		// Write immediately to avoid race conditions
		$db = Database::getInstance();
		$db->write(
			'UPDATE alliance SET alliance_deaths = alliance_deaths + 1 WHERE ' . self::SQL,
			$this->SQLID,
		);
		$this->deaths++;
	}

	/**
	 * Get (HTML-safe) alliance description for display.
	 */
	public function getDescription(): string {
		if ($this->description === null) {
			return '';
		}
		return htmlentities($this->description);
	}

	public function setAllianceDescription(string $description, ?Player $player = null): void {
		$description = word_filter($description);
		if ($description === $this->description) {
			return;
		}
		if ($player !== null) {
			$boxDescription = 'Alliance ' . $this->getAllianceBBLink() . ' had their description changed to:' . EOL . EOL . $description;
			$player->sendMessageToBox(BOX_ALLIANCE_DESCRIPTIONS, $boxDescription);
		}
		$this->description = $description;
	}

	public function hasFlagship(): bool {
		return $this->flagshipPlayerID !== 0;
	}

	/**
	 * Get the player ID of the player designated as the alliance flagship.
	 * Returns 0 if no flagship.
	 */
	public function getFlagshipPlayerID(): int {
		return $this->flagshipPlayerID;
	}

	/**
	 * Designate a player as the alliance flagship by their player ID.
	 */
	public function setFlagshipPlayerID(int $playerID): void {
		if ($this->flagshipPlayerID === $playerID) {
			return;
		}
		$this->flagshipPlayerID = $playerID;
	}

	public function scheduleOperation(int $time): void {
		$db = Database::getInstance();
		$db->transaction(function() use ($db, $time): void {
			$db->insert('alliance_has_op', [...$this->SQLID, 'time' => $time]);
			NpcRaiders::syncOpResponses($this);
		});
	}

	public function cancelOperation(): void {
		$db = Database::getInstance();
		$db->transaction(function() use ($db): void {
			$db->delete('alliance_has_op', $this->SQLID);
			$db->delete('alliance_has_op_response', $this->SQLID);
		});
	}

	public function getJoinRestriction(Player $player, bool $doAllianceCheck = true, bool $doRecruitingCheck = true): string|false {
		if ($player->getGame()->isGameType(Game::GAME_TYPE_DRAFT)) {
			return 'Alliance members will be selected by the Draft Leaders.';
		}
		if (!$player->getAccount()->isValidated()) {
			return 'You cannot join an alliance until you validate your account.';
		}
		if ($this->hasDisbanded()) {
			return 'This alliance has disbanded!';
		}
		if ($doAllianceCheck && $player->hasAlliance()) {
			return 'You are already in an alliance!';
		}
		if ($doRecruitingCheck && !$this->isRecruiting()) {
			return 'This alliance is not currently accepting new recruits.';
		}
		if ($player->getAllianceJoinable() > Epoch::time()) {
			return 'You cannot join another alliance for ' . format_time($player->getAllianceJoinable() - Epoch::time()) . '.';
		}
		if (!$this->hasRoomForPlayer($player)) {
			return 'There is not currently enough room for you in this alliance.';
		}
		return false; // player is allowed to join alliance
	}

	public function hasRoomForPlayer(?Player $player = null): bool {
		if ($this->getNumMembers() >= $this->getGame()->getAllianceMaxPlayers()) {
			return false;
		}
		if ($player === null || $player->hasNewbieStatus()) {
			return true;
		}
		return $this->getNumVeterans() < $this->getGame()->getAllianceMaxVets();
	}

	/**
	 * Number of members who are currently non-Newbie status (excluding NPCs)
	 */
	public function getNumVeterans(): int {
		$numVeterans = 0;
		foreach ($this->getMembers(includeNpc: false) as $player) {
			if (!$player->hasNewbieStatus()) {
				$numVeterans++;
			}
		}
		return $numVeterans;
	}

	public function getNumMembers(): int {
		return count($this->getMembers(includeNpc: true));
	}

	public function update(): void {
		// We do not update kills, deaths, and alliance_account here
		// because they are updated separately for race condition safety.
		$db = Database::getInstance();
		$db->update(
			'alliance',
			[
				'alliance_password' => $this->password,
				'recruiting' => $db->escapeBoolean($this->recruiting),
				'alliance_description' => $this->description,
				'`mod`' => $this->motd,
				'img_src' => $this->imgSrc,
				'discord_server' => $this->discordServer,
				'discord_channel' => $this->discordChannel,
				'flagship_player_id' => $this->flagshipPlayerID,
				'leader_player_id' => $this->leaderPlayerID,
			],
			$this->SQLID,
		);
	}

	/**
	 * Returns the members of this alliance as an array of Player objects.
	 *
	 * @return array<int, Player>
	 */
	public function getMembers(bool $includeNpc): array {
		$members = Player::getAlliancePlayers($this->getGameID(), $this->getAllianceID());
		if (!$includeNpc) {
			$members = array_filter($members, fn($player) => !$player->isNPC());
		}
		return $members;
	}

	/**
	 * @return array<int, Player>
	 */
	public function getNpcs(): array {
		return array_filter(
			$this->getMembers(includeNpc: true),
			fn($player) => $player->isNPC(),
		);
	}

	/**
	 * @return array<int>
	 */
	public function getActiveIDs(): array {
		$activeIDs = [];

		$db = Database::getInstance();
		$dbResult = $db->read('SELECT player.player_id
						FROM active_session
						JOIN player USING(account_id, game_id)
						WHERE ' . self::SQL . ' AND last_accessed >= :inactive_time', [
			...$this->SQLID,
			'inactive_time' => $db->escapeNumber(Epoch::time() - TIME_BEFORE_INACTIVE),
		]);

		foreach ($dbResult->records() as $dbRecord) {
			$activeIDs[] = $dbRecord->getInt('player_id');
		}

		return $activeIDs;
	}

	/**
	 * Return all planets owned by members of this alliance.
	 *
	 * @return array<Planet>
	 */
	public function getPlanets(): array {
		$db = Database::getInstance();
		$dbResult = $db->read('SELECT planet.*
			FROM player
			JOIN planet ON player.player_id = planet.owner_player_id
			WHERE player.game_id = :game_id
			AND player.alliance_id = :alliance_id
			ORDER BY planet.sector_id
		', $this->SQLID);
		$planets = [];
		foreach ($dbResult->records() as $dbRecord) {
			$planets[] = Planet::getPlanet($this->gameID, $dbRecord->getInt('sector_id'), false, $dbRecord);
		}
		return $planets;
	}

	/**
	 * Return array of sector_id for sectors in the alliance seedlist.
	 *
	 * @return array<int>
	 */
	public function getSeedlist(): array {
		if (!isset($this->seedlist)) {
			$db = Database::getInstance();
			$dbResult = $db->select('alliance_has_seedlist', $this->SQLID, ['sector_id']);
			$this->seedlist = [];
			foreach ($dbResult->records() as $dbRecord) {
				$this->seedlist[] = $dbRecord->getInt('sector_id');
			}
		}
		return $this->seedlist;
	}

	/**
	 * Is the given sector in the alliance seedlist?
	 */
	public function isInSeedlist(Sector $sector): bool {
		return in_array($sector->getSectorID(), $this->getSeedlist(), true);
	}

	/**
	 * Create the default roles for this alliance.
	 * This should only be called once after the alliance is created.
	 */
	public function createDefaultRoles(string $newMemberPermission = 'basic'): void {
		$this->createDefaultRole('leader');
		$this->createDefaultRole($newMemberPermission);
	}

	private function createDefaultRole(string $permission): void {
		if ($permission === 'leader') {
			$roleID = ALLIANCE_ROLE_LEADER;
			$roleName = 'Leader';
		} else {
			$roleID = ALLIANCE_ROLE_NEW_MEMBER;
			$roleName = 'New Member';
		}

		switch ($permission) {
			case 'leader':
			case 'full':
				$withPerDay = ALLIANCE_BANK_UNLIMITED;
				$removeMember = true;
				$changePass = true;
				$changeMOD = true;
				$changeRoles = true;
				$planetAccess = true;
				$exemptWith = true;
				$mbMessages = true;
				$sendAllMsg = true;
				$opLeader = true;
				$viewBonds = true;
				$manageNpcs = true;
				break;
			case 'none':
				$withPerDay = 0;
				$removeMember = false;
				$changePass = false;
				$changeMOD = false;
				$changeRoles = false;
				$planetAccess = false;
				$exemptWith = false;
				$mbMessages = false;
				$sendAllMsg = false;
				$opLeader = false;
				$viewBonds = false;
				$manageNpcs = false;
				break;
			case 'basic':
				$withPerDay = ALLIANCE_BANK_UNLIMITED;
				$removeMember = false;
				$changePass = false;
				$changeMOD = false;
				$changeRoles = false;
				$planetAccess = true;
				$exemptWith = false;
				$mbMessages = false;
				$sendAllMsg = false;
				$opLeader = false;
				$viewBonds = false;
				$manageNpcs = true;
				break;
			default:
				throw new Exception('Unknown alliance role permission: ' . $permission);
		}

		$db = Database::getInstance();
		$db->insert('alliance_has_roles', [
			...$this->SQLID,
			'role_id' => $roleID,
			'role' => $roleName,
			'with_per_day' => $withPerDay,
			'remove_member' => $db->escapeBoolean($removeMember),
			'change_pass' => $db->escapeBoolean($changePass),
			'change_mod' => $db->escapeBoolean($changeMOD),
			'change_roles' => $db->escapeBoolean($changeRoles),
			'planet_access' => $db->escapeBoolean($planetAccess),
			'exempt_with' => $db->escapeBoolean($exemptWith),
			'mb_messages' => $db->escapeBoolean($mbMessages),
			'send_alliance_msg' => $db->escapeBoolean($sendAllMsg),
			'op_leader' => $db->escapeBoolean($opLeader),
			'view_bonds' => $db->escapeBoolean($viewBonds),
			'manage_npcs' => $db->escapeBoolean($manageNpcs),
		]);
	}

}
