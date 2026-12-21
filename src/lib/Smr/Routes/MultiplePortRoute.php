<?php declare(strict_types=1);

namespace Smr\Routes;

use Override;

class MultiplePortRoute extends Route {

	public function __construct(
		private readonly Route $forwardRoute,
		private readonly OneWayRoute $returnRoute,
	) {}

	public function getForwardRoute(): Route {
		return $this->forwardRoute;
	}

	public function getReturnRoute(): OneWayRoute {
		return $this->returnRoute;
	}

	#[Override]
	public function getOneWayRoutes(): array {
		return array_merge($this->forwardRoute->getOneWayRoutes(), $this->returnRoute->getOneWayRoutes());
	}

	#[Override]
	public function containsPort(int $sectorID): bool {
		return ($this->forwardRoute->containsPort($sectorID) || $this->returnRoute->containsPort($sectorID));
	}

	#[Override]
	public function getPortSectorIDs(): array {
		return array_unique(array_merge($this->forwardRoute->getPortSectorIDs(), $this->returnRoute->getPortSectorIDs()));
	}

	#[Override]
	public function getTurnsForRoute(): int {
		return $this->forwardRoute->getTurnsForRoute() + $this->returnRoute->getTurnsForRoute();
	}

	#[Override]
	public function getMoneyMultiplierSum(): int {
		return $this->forwardRoute->getMoneyMultiplierSum() + $this->returnRoute->getMoneyMultiplierSum();
	}

	#[Override]
	public function getExpMultiplierSum(): int {
		return $this->forwardRoute->getExpMultiplierSum() + $this->returnRoute->getExpMultiplierSum();
	}

	#[Override]
	public function getRouteString(): string {
		return $this->forwardRoute->getRouteString() . "\n" . $this->returnRoute->getRouteString();
	}

}
