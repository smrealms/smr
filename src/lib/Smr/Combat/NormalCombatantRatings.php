<?php declare(strict_types=1);

namespace Smr\Combat;

/**
 * Consistently scaled combat ratings for ships, ports, and planets.
 *
 * @phpstan-require-implements NormalCombatantInterface
 */
trait NormalCombatantRatings {

	public function getNumWeapons(): int {
		return count($this->getWeapons());
	}

	public function getAttackRating(): int {
		$drones = $this->createCombatDrones();
		$weaponDamage = $this->getTotalShieldDamage() + $this->getTotalArmourDamage();
		$droneDamage = $drones->getAmount() * $drones->getShieldDamage();
		return IRound(($weaponDamage + $droneDamage) / 40);
	}

	public function getDefense(): int {
		return $this->getShields() + $this->getArmour() + $this->getCDs() * CD_ARMOUR;
	}

	public function getDefenseRating(): int {
		return IRound($this->getDefense() / 100);
	}

	public function getMaxDefenseRating(): int {
		return IRound(($this->getMaxShields() + $this->getMaxArmour() + $this->getMaxCDs() * CD_ARMOUR) / 100);
	}

	public function getTotalShieldDamage(): int {
		$shieldDamage = 0;
		foreach ($this->getWeapons() as $weapon) {
			$shieldDamage += $weapon->getShieldDamage();
		}
		return $shieldDamage;
	}

	public function getTotalArmourDamage(): int {
		$armourDamage = 0;
		foreach ($this->getWeapons() as $weapon) {
			$armourDamage += $weapon->getArmourDamage();
		}
		return $armourDamage;
	}

}
