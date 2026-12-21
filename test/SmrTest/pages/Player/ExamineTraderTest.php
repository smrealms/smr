<?php declare(strict_types=1);

namespace SmrTest\pages\Player;

use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Smr\Combat\Weapon\Weapon;
use Smr\Container\DiContainer;
use Smr\Exceptions\UserError;
use Smr\Pages\Player\AttackPortConfirmRenderer;
use Smr\Pages\Player\ExamineFriendlyTrader;
use Smr\Pages\Player\ExamineFriendlyTraderRenderer;
use Smr\Pages\Player\ExaminePlanetRenderer;
use Smr\Pages\Player\ExamineTrader;
use Smr\Pages\Player\ExamineTraderRenderer;
use Smr\Pages\Shared\CombatPreviewRenderer;
use Smr\Pages\Shared\ShipHardwareRenderer;
use Smr\Pages\Shared\ShipWeaponsRenderer;
use Smr\Planet;
use Smr\Player;
use Smr\Port;
use Smr\Sector;
use Smr\Session;
use Smr\Ship;
use Smr\ShipType;
use Smr\Template;
use SmrTest\Fakes\PlayerFake;
use SmrTest\TestUtils;

#[CoversClass(ExamineTrader::class)]
#[CoversClass(ExamineFriendlyTrader::class)]
#[CoversClass(ExamineFriendlyTraderRenderer::class)]
#[CoversClass(ExamineTraderRenderer::class)]
#[CoversClass(AttackPortConfirmRenderer::class)]
#[CoversClass(ExaminePlanetRenderer::class)]
#[CoversClass(CombatPreviewRenderer::class)]
#[CoversClass(ShipHardwareRenderer::class)]
#[CoversClass(ShipWeaponsRenderer::class)]
#[CoversClass(Player::class)]
class ExamineTraderTest extends TestCase {

	private const int TARGET_PLAYER_ID = 2;

	#[Override]
	protected function tearDown(): void {
		Player::clearCache();
		DiContainer::initialize(false);
	}

	private function cacheTarget(Player $target): void {
		new ReflectionProperty(Player::class, 'CACHE_PLAYERS')->setValue(
			null,
			[self::TARGET_PLAYER_ID => $target],
		);
	}

	/**
	 * @param class-string<ExamineFriendlyTrader|ExamineTrader> $pageClass
	 */
	#[TestWith([true, ExamineFriendlyTrader::class])]
	#[TestWith([false, ExamineTrader::class])]
	public function test_getExamineTraderHREF_routes_by_alliance(bool $isAllied, string $pageClass): void {
		$session = $this->createMock(Session::class);
		$session->expects(self::once())
			->method('addLink')
			->with(self::isInstanceOf($pageClass))
			->willReturn('test')
			->seal();
		DiContainer::getContainer()->set(Session::class, $session);

		$target = new PlayerFake(gameID: 1, accountID: 2, playerID: self::TARGET_PLAYER_ID);
		$viewer = $this->createStub(Player::class);
		$viewer->method('traderMAPAlliance')->willReturn($isAllied);

		self::assertStringEndsWith('?sn=test', $target->getExamineTraderHREF($viewer));
	}

	public function test_build_shows_allied_ship_details(): void {
		$weapon = $this->createStub(Weapon::class);
		$weapon->method('getName')->willReturn('<span class="green">Pulse Laser+</span>');
		$ship = $this->createStub(Ship::class);
		$ship->method('getName')->willReturn('Allied Ship');
		$ship->method('getShields')->willReturn(237);
		$ship->method('getMaxShields')->willReturn(400);
		$ship->method('getArmour')->willReturn(163);
		$ship->method('getMaxArmour')->willReturn(300);
		$ship->method('getCDs')->willReturn(57);
		$ship->method('getMaxCDs')->willReturn(100);
		$ship->method('getHardware')->willReturnCallback(fn(?int $hardwareTypeID): int => match ($hardwareTypeID) {
			HARDWARE_COMBAT => 57,
			HARDWARE_SCANNER => 1,
			default => 0,
		});
		$shipType = $this->createStub(ShipType::class);
		$shipType->method('getMaxHardware')->willReturnCallback(fn(int $hardwareTypeID): int => match ($hardwareTypeID) {
			HARDWARE_COMBAT => 100,
			default => 0,
		});
		$ship->method('getType')->willReturn($shipType);
		$ship->method('hasWeapons')->willReturn(true);
		$ship->method('getWeapons')->willReturn([$weapon]);

		$target = $this->createStub(Player::class);
		$target->method('getShip')->willReturn($ship);
		$target->method('getLinkedDisplayName')->willReturn('Allied Pilot');
		$target->method('getCustomShipName')->willReturn('Custom Ship Name');
		$this->cacheTarget($target);

		$sector = $this->createStub(Sector::class);
		$sector->method('getOtherTraders')->willReturn([self::TARGET_PLAYER_ID => $target]);
		$player = $this->createStub(Player::class);
		$player->method('traderMAPAlliance')->willReturn(true);
		$player->method('canSee')->willReturn(true);
		$player->method('getSector')->willReturn($sector);

		$template = new Template();
		new ExamineFriendlyTrader(self::TARGET_PLAYER_ID)->build($player, $template);
		self::assertSame('Examine Ship', $template->pageTopic);
		self::assertNotNull($template->pageRenderer);
		ob_start();
		($template->pageRenderer)();
		$output = ob_get_clean();
		self::assertIsString($output);
		self::assertStringContainsString('Allied Ship', $output);
		self::assertStringNotContainsString('Custom Ship Name', $output);
		self::assertStringContainsString('237/400', $output);
		self::assertStringContainsString('163/300', $output);
		self::assertStringContainsString('Combat Drones : 57/100', $output);
		self::assertStringContainsString('CIJSD : ---*-', $output);
		self::assertStringNotContainsString('id="shields"', $output);
		self::assertStringContainsString('>Pilot</th>', $output);
		self::assertStringContainsString('Allied Pilot', $output);
		self::assertStringContainsString('class="weaponList"', $output);
		self::assertStringContainsString('<span class="green">Pulse Laser+</span>', $output);
		self::assertStringContainsString('Total Damage:', $output);
		self::assertStringNotContainsString('class="wep1"', $output);
		self::assertStringNotContainsString('Attack Trader', $output);
	}

	public function test_build_preserves_enemy_attack_preview(): void {
		$target = $this->createStub(Player::class);
		$this->cacheTarget($target);

		$sector = $this->createStub(Sector::class);
		$sector->method('getPotentialFightingTraders')->willReturn([
			'Attackers' => [],
			'Defenders' => [],
		]);
		$player = $this->createStub(Player::class);
		$player->method('getSector')->willReturn($sector);
		$player->method('hasNewbieTurns')->willReturn(true);

		$template = new Template();
		new ExamineTrader(self::TARGET_PLAYER_ID)->build($player, $template);
		self::assertNotNull($template->pageRenderer);
		ob_start();
		($template->pageRenderer)();
		$output = ob_get_clean();
		self::assertIsString($output);
		self::assertStringContainsString('You are under newbie protection!', $output);
		self::assertStringNotContainsString('Defenders (0)', $output);
		self::assertStringNotContainsString('Ship Details', $output);
	}

	public function test_render_displays_defense_capacities_for_scanner(): void {
		$target = $this->createStub(Player::class);
		$ally = $this->createStub(Player::class);
		// Set up ships so that Armour/CD bars are each half the height of the shield bar.
		foreach ([$target, $ally] as $fleetPlayer) {
			$ship = $this->createStub(Ship::class);
			$ship->method('getMaxShields')->willReturn(600);
			$ship->method('getShields')->willReturn(300);
			$ship->method('getMaxArmour')->willReturn(300);
			$ship->method('getMaxCDs')->willReturn(100);
			$ship->method('getCDs')->willReturn(50);
			$ship->method('getAttackRating')->willReturn(7);
			$ship->method('getDisplayAttackRating')->willReturn(19);
			$ship->method('getDefenseRating')->willReturn(5);
			$ship->method('getDisplayDefenseRating')->willReturn(22);
			$ship->method('getMaxDefenseRating')->willReturn(12);
			$ship->method('getNumWeapons')->willReturn(3);
			$ship->method('getPlayer')->willReturn($fleetPlayer);
			$fleetPlayer->method('getShip')->willReturn($ship);
		}

		$sector = $this->createStub(Sector::class);
		$sector->method('getPotentialFightingTraders')->willReturn([
			'Attackers' => [1 => $ally, 3 => $ally],
			'Defenders' => [2 => $target],
		]);
		$player = $this->createStub(Player::class);
		$player->method('hasNewbieTurns')->willReturn(true);
		$player->method('traderMAPAlliance')->willReturnCallback(fn(Player $other): bool => $other === $ally);
		$scannerShip = $this->createStub(Ship::class);
		$scannerShip->method('hasScanner')->willReturn(true);

		ob_start();
		ExamineTraderRenderer::render(
			TargetPlayer: $target,
			NewbieKill: false,
			ThisPlayer: $player,
			ThisSector: $sector,
			ThisShip: $scannerShip,
		);
		$output = ob_get_clean();
		self::assertIsString($output);
		self::assertStringContainsString('Attackers (2)', $output);
		self::assertStringContainsString('Defenders (1)', $output);
		self::assertSame(3, substr_count(haystack: $output, needle: '<tr>'));
		self::assertStringContainsString('Weapons: 3', $output);
		self::assertStringContainsString('examineDefenseBar shields" style="height:100%" title="Shields"', $output);
		self::assertStringContainsString('examineDefenseBar cds" style="height:50%" title="Combat Drones"', $output);
		self::assertStringContainsString('examineDefenseBar red" style="height:50%" title="Armour"', $output);
		self::assertSame(6, substr_count(haystack: $output, needle: '<span style="height:50%">'));
		self::assertSame(3, substr_count(haystack: $output, needle: '<span style="height:0%">'));
		self::assertStringContainsString('Rating: 7/' . get_colored_text_range(value: 5, maxValue: 12, text: '5'), $output);
		self::assertStringContainsString('Rating: 19/' . get_colored_text_range(value: 22, maxValue: 12, text: '22'), $output);
	}

	public function test_render_leaves_empty_slot_for_unsupported_hardware(): void {
		$ship = $this->createStub(Ship::class);
		$ship->method('getMaxShields')->willReturn(600);
		$ship->method('getMaxArmour')->willReturn(300);
		$ship->method('hasScanner')->willReturn(true);
		$player = $this->createStub(Player::class);
		$player->method('getShip')->willReturn($ship);
		$player->method('hasNewbieTurns')->willReturn(true);
		$sector = $this->createStub(Sector::class);
		$sector->method('getPotentialFightingTraders')->willReturn(['Attackers' => [$player], 'Defenders' => []]);

		ob_start();
		ExamineTraderRenderer::render(
			TargetPlayer: $player,
			NewbieKill: false,
			ThisPlayer: $player,
			ThisSector: $sector,
			ThisShip: $ship,
		);
		$output = ob_get_clean();
		self::assertIsString($output);
		self::assertStringNotContainsString('examineDefenseBar cds', $output);
		self::assertMatchesRegularExpression(
			'/examineDefenseBar shields.*examineDefenseBarPlaceholder.*examineDefenseBar red/s',
			$output,
		);
	}

	public function test_render_scales_port_and_attacking_ships_separately(): void {
		$ship = $this->createStub(Ship::class);
		$ship->method('hasScanner')->willReturn(true);
		$ship->method('getMaxShields')->willReturn(600);
		$ship->method('getShields')->willReturn(300);
		$player = $this->createStub(Player::class);
		$player->method('getShip')->willReturn($ship);
		$port = $this->createStub(Port::class);
		$port->method('getCombatName')->willReturn('Port 42');
		$port->method('getLevel')->willReturn(3);
		// Set up port so that it has 10x as much shield capacity as the attacking ship,
		// but this shouldn't impact ship bar size because the attacker/defender bar
		// sizes are decoupled in ship vs. port.
		$port->method('getMaxShields')->willReturn(6000);
		$port->method('getShields')->willReturn(1500);
		$port->method('getAttackRating')->willReturn(40);
		$port->method('getDefenseRating')->willReturn(15);
		$port->method('getMaxDefenseRating')->willReturn(60);
		$port->method('getNumWeapons')->willReturn(6);

		ob_start();
		AttackPortConfirmRenderer::render(
			PortAttackHREF: '?attack',
			Port: $port,
			EligibleAttackers: [$player],
			ThisPlayer: $player,
		);
		$output = ob_get_clean();
		self::assertIsString($output);
		self::assertStringContainsString('Attackers (1)', $output);
		self::assertStringContainsString('Defenders (1)', $output);
		self::assertStringContainsString('Port 42', $output);
		self::assertStringContainsString('Level: 3', $output);
		self::assertStringContainsString('Turrets: 6', $output);
		self::assertStringContainsString('Rating: 40/' . get_colored_text_range(value: 15, maxValue: 60, text: '15'), $output);
		self::assertStringContainsString('class="buttonA enemyExamine" href="?attack">Attack Port', $output);
		self::assertSame(2, substr_count(haystack: $output, needle: 'examineDefenseBar shields" style="height:100%'));
		self::assertStringContainsString('<span style="height:50%">', $output);
		self::assertStringContainsString('<span style="height:25%">', $output);

		// The entire middle panel must be updated together, including the port's bars.
		$session = $this->createStub(Session::class);
		$session->method('addAjaxReturns')->willReturn(false);
		DiContainer::getContainer()->set(Session::class, $session);
		$template = new Template();
		$method = TestUtils::getPrivateMethod($template, 'convertHtmlToAjaxXml');
		$html = '<!DOCTYPE html><html><body><div id="middle_panel">' . $output . '</div></body></html>';
		$xml = $method->invoke($template, $html, true);
		self::assertIsString($xml);
		self::assertStringStartsWith('<middle_panel>', $xml);
		self::assertStringContainsString('examineDefenseBar', $xml);
	}

	public function test_render_planet_shows_only_attacking_fleet(): void {
		$ship = $this->createStub(Ship::class);
		$ship->method('hasScanner')->willReturn(true);
		$ship->method('getMaxShields')->willReturn(600);
		$ship->method('getShields')->willReturn(300);
		$player = $this->createStub(Player::class);
		$player->method('getShip')->willReturn($ship);
		$planet = $this->createStub(Planet::class);
		$planet->method('getDisplayName')->willReturn('Enemy Planet');
		$planet->method('getTypeImage')->willReturn('images/planet.gif');
		$planet->method('getAttackHREF')->willReturn('?attack');
		$planet->method('getAttackRating')->willThrowException(new LogicException('Planet rating is private'));
		$planet->method('getMaxShields')->willThrowException(new LogicException('Planet defenses are private'));

		ob_start();
		ExaminePlanetRenderer::render(
			ThisPlanet: $planet,
			PlanetLand: false,
			EligibleAttackers: [$player],
			ThisPlayer: $player,
		);
		$output = ob_get_clean();
		self::assertIsString($output);
		self::assertStringContainsString('Enemy Planet', $output);
		self::assertStringContainsString('Attack Planet', $output);
		self::assertStringContainsString('Attackers (1)', $output);
		self::assertStringNotContainsString('Defenders', $output);
		self::assertSame(1, substr_count(haystack: $output, needle: 'examineDefenseBar shields" style="height:100%'));

		$session = $this->createStub(Session::class);
		$session->method('addAjaxReturns')->willReturn(false);
		DiContainer::getContainer()->set(Session::class, $session);
		$template = new Template();
		$method = TestUtils::getPrivateMethod($template, 'convertHtmlToAjaxXml');
		$html = '<!DOCTYPE html><html><body><div id="middle_panel">' . $output . '</div></body></html>';
		$xml = $method->invoke($template, $html, true);
		self::assertIsString($xml);
		self::assertStringStartsWith('<middle_panel>', $xml);
		self::assertStringContainsString('examineDefenseBar', $xml);
	}

	public function test_build_rejects_allied_ship_outside_sector(): void {
		$target = $this->createStub(Player::class);
		$this->cacheTarget($target);

		$sector = $this->createStub(Sector::class);
		$sector->method('getOtherTraders')->willReturn([]);
		$player = $this->createStub(Player::class);
		$player->method('traderMAPAlliance')->willReturn(true);
		$player->method('getSector')->willReturn($sector);

		$this->expectException(UserError::class);
		$this->expectExceptionMessageIs('Target is no longer visible in this sector.');
		new ExamineFriendlyTrader(self::TARGET_PLAYER_ID)->build($player, new Template());
	}

	public function test_build_rejects_ship_after_alliance_change(): void {
		$target = $this->createStub(Player::class);
		$this->cacheTarget($target);
		$player = $this->createStub(Player::class);

		$this->expectException(UserError::class);
		$this->expectExceptionMessageIs('Target is no longer allied with you.');
		new ExamineFriendlyTrader(self::TARGET_PLAYER_ID)->build($player, new Template());
	}

}
