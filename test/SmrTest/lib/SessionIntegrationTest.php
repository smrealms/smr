<?php declare(strict_types=1);

namespace SmrTest\lib;

use Exception;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Smr\Account;
use Smr\Container\DiContainer;
use Smr\Page\Page;
use Smr\Session;
use SmrTest\BaseIntegrationSpec;

#[CoversClass(Session::class)]
class SessionIntegrationTest extends BaseIntegrationSpec {

	private Session $session;

	#[Override]
	protected function setUp(): void {
		// Start each test with a fresh container (and Smr\Session).
		// This ensures the independence of each test.
		DiContainer::initialize(false);
		$this->session = Session::getInstance();
	}

	#[Override]
	protected function tearDown(): void {
		// Clear superglobals to avoid impacting other tests
		$_REQUEST = [];
		$_COOKIE = [];
	}

	public function test_game(): void {
		// Sessions are initialized with no game
		self::assertFalse($this->session->hasGame());
		self::assertSame(0, $this->session->getGameID());

		// Now update the game
		$gameID = 3;
		$this->session->updateGame($gameID);
		self::assertTrue($this->session->hasGame());
		self::assertSame($gameID, $this->session->getGameID());
	}

	public function test_account(): void {
		// Sessions are initialized with no account
		self::assertFalse($this->session->hasAccount());
		self::assertSame(0, $this->session->getAccountID());

		// Now update the account
		$account = $this->createStub(Account::class);
		$account
			->method('getAccountID')
			->willReturn(7);
		$this->session->setAccount($account);
		self::assertTrue($this->session->hasAccount());
		self::assertSame(7, $this->session->getAccountID());
	}

	public function test_getSN(): void {
		// If there is no 'sn' parameter of the $_REQUEST superglobal,
		// then we get an empty SN.
		self::assertSame('', $this->session->getSN());

		// Now create a new Session with a specific 'sn' parameter set.
		$sn = 'some_sn';
		$_REQUEST['sn'] = $sn;
		$session = DiContainer::makeClass(Session::class);
		self::assertSame($sn, $session->getSN());
	}

	public function test_getSessionID(): void {
		// The default Session ID is a random 32-length string
		self::assertSame(32, strlen($this->session->getSessionID()));

		// Create a Session with a specific ID
		$sessionID = md5('hello');
		$_COOKIE['session_id'] = $sessionID;
		$session = DiContainer::makeClass(Session::class);
		self::assertSame($sessionID, $session->getSessionID());

		// If we try to use a session ID with fewer than 32 chars,
		// we get a random ID instead
		$sessionID = 'hello';
		$_COOKIE['session_id'] = $sessionID;
		$session = DiContainer::makeClass(Session::class);
		self::assertNotEquals($sessionID, $session->getSessionID());
	}

	public function test_getSessionID_rejects_nonstring_cookie(): void {
		$_COOKIE['session_id'] = ['not a session ID'];
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIsOrContains('Array key [session_id] must be a string, got array:');
		DiContainer::makeClass(Session::class);
	}

	#[TestWith(['0', false])]
	#[TestWith(['1', true])] // only 1 is true
	#[TestWith(['2', false])]
	public function test_ajax(string $ajax, bool $expected): void {
		$_REQUEST['ajax'] = $ajax;
		self::assertSame($expected, DiContainer::makeClass(Session::class)->ajax);
	}

	public function test_ajax_empty(): void {
		// If $_REQUEST is empty, ajax is false
		self::assertFalse($this->session->ajax);
	}

	public function test_ajax_nonint_exception(): void {
		// Must be int-valued (i.e. castable to int is insufficient)
		$_REQUEST['ajax'] = '1 and stuff';
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Value has the wrong type for index `ajax`: \'1 and stuff\'');
		DiContainer::makeClass(Session::class);
	}

	public function test_getCurrentPage_throws(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('The session has no current page!');
		$this->session->getCurrentPage();
	}

	public function test_current_page(): void {
		// With an empty session, there should be no current page
		self::assertFalse($this->session->hasCurrentPage());

		// Add a page to the session so that we can find it later.
		// (This mimics Page::href but with better access to the SN.)
		$page = new Page();
		$sn = $this->session->addLink($page);
		$this->session->update();

		// Create a new Session, requesting the SN we just made
		$_REQUEST['sn'] = $sn;
		$_COOKIE['session_id'] = $this->session->getSessionID();
		$session = DiContainer::makeClass(Session::class);

		// Now we should be able to find this sn in the session
		self::assertTrue($session->hasCurrentPage());

		// The current page should now be accessible
		$sessionPage = $session->getCurrentPage();
		self::assertEquals($page, $sessionPage);

		// We can now change the current page (even if same object)
		$page2 = new Page();
		$session->setCurrentPage($page2);
		// Old references to $sessionPage should not be modified
		self::assertEquals($page, $sessionPage);
		// But a new reference should be updated
		$sessionPage2 = $session->getCurrentPage();
		self::assertSame($page2, $sessionPage2);

		// If we make a new session, but keep the same SN, we should still get
		// the updated page, even though it wasn't the one originally associated
		// with this SN.
		$session->update();
		$_REQUEST['ajax'] = '1'; // simulate AJAX refresh
		$session = DiContainer::makeClass(Session::class);
		self::assertEquals($sessionPage2, $session->getCurrentPage());
		$_REQUEST['ajax'] = '0'; // simulate F5 refresh
		$session = DiContainer::makeClass(Session::class);
		self::assertEquals($sessionPage2, $session->getCurrentPage());

		// If we destroy the Session, then the current page should no longer
		// be accessible to a new Session.
		$session->destroy();
		$session = DiContainer::makeClass(Session::class);
		self::assertFalse($session->hasCurrentPage());
	}

	public function test_addLink(): void {
		// If we add two different pages, we should get different SNs.
		$page = new Page();
		$sn = $this->session->addLink($page);

		$page2 = clone $page;
		$page2->allowAjax = !$page->allowAjax; // modify object
		self::assertNotEquals($sn, $this->session->addLink($page2));
	}

	public function test_addLink_page_already_added(): void {
		// If we add the same page object twice, it will give the same SN.
		$page = new Page();
		$sn = $this->session->addLink($page);
		self::assertSame($sn, $this->session->addLink($page));

		// This works if the pages are equal, but not the same object.
		$page2 = clone $page;
		self::assertNotSame($page, $page2);
		self::assertSame($sn, $this->session->addLink($page2));

		// It also works if we modify the page object (though this isn't
		// recommended, we clone when adding from Page::href to avoid this).
		$page->allowAjax = true;
		self::assertSame($sn, $this->session->addLink($page));
	}

	public function test_clearLinks(): void {
		srand(0); // seed rng to avoid getting the same random SN twice
		$page = new Page();
		$sn = $this->session->addLink($page);

		// After clearing links, the same page will return a different SN.
		$this->session->clearLinks();
		self::assertNotSame($sn, $this->session->addLink($page));
	}

	public function test_getRequestVar(): void {
		// Initialize the current page so that we can update it
		$page = new Page();
		$this->session->setCurrentPage($page);

		// Prepare request values
		$_REQUEST = [
			'str' => 'foo',
			'int' => '4',
			'arr' => ['5', '6'],
		];

		// Check the following conditions:
		// 1. The index is not set in the current Session data beforehand
		// 2. We return the expected value from getRequestVar
		// 3. The value is stored in the current Session data afterwards
		self::assertArrayNotHasKey('str', $this->session->getRequestData());
		self::assertSame('foo', $this->session->getRequestVar('str'));
		self::assertSame('foo', $this->session->getRequestData()['str']);

		self::assertArrayNotHasKey('int', $this->session->getRequestData());
		self::assertSame(4, $this->session->getRequestVarInt('int'));
		self::assertSame(4, $this->session->getRequestData()['int']);

		self::assertArrayNotHasKey('arr', $this->session->getRequestData());
		self::assertSame([5, 6], $this->session->getRequestVarIntArray('arr'));
		self::assertSame([5, 6], $this->session->getRequestData()['arr']);
	}

}
