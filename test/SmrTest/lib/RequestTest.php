<?php declare(strict_types=1);

namespace SmrTest\lib;

use Exception;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Smr\Container\DiContainer;
use Smr\Request;
use Smr\Session;

#[CoversClass(Request::class)]
class RequestTest extends TestCase {

	#[Override]
	public static function setUpBeforeClass(): void {
		// All request variables are stored by PHP as strings
		$_REQUEST = [
			'bool' => 'true',
			'int' => '2',
			'float' => '3.14',
			'str' => 'ing',
			'str_padded' => '   ing ',
			'array_empty' => [],
			'array_str' => ['a', 'b', 'c'],
			'array_int' => ['1', '2', '3'],
			'array_str_keys' => ['a' => 1, 'b' => 2, 'c' => 3],
		];
	}

	#[Override]
	protected function setUp(): void {
		// Reset the DI container for each test to ensure independence.
		DiContainer::initialize(false);
	}

	/**
	 * Insert a mock Session into the DI container to return the input $var
	 * when getRequestData is called on it.
	 *
	 * @param array<string, mixed> $var
	 */
	private function setVar(array $var): void {
		$session = $this->createStub(Session::class);
		$session
			->method('getRequestData')
			->willReturn($var);
		DiContainer::getContainer()->set(Session::class, $session);
	}

	//------------------------------------------------------------------------

	public function test_has(): void {
		// An index that exists
		self::assertTrue(Request::has('str'));
		// An index that doesn't exist
		self::assertFalse(Request::has('noexist'));
	}

	//------------------------------------------------------------------------

	public function test_getBool(): void {
		// An index that exists, with default
		self::assertTrue(Request::getBool('bool', false));
		// An index that exists, no default
		self::assertTrue(Request::getBool('bool'));
		// An index that doesn't exist, with default
		self::assertFalse(Request::getBool('noexist', false));
	}

	public function test_getBool_exception_missing(): void {
		// An index that doesn't exist, no default
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('No request variable or empty string for index "noexist"');
		Request::getBool('noexist');
	}

	public function test_getBool_exception_not_boolean(): void {
		// An index whose value is not a boolean
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Value has the wrong type for index `int`: \'2\'');
		Request::getBool('int');
	}

	public function test_getX_returns_default_for_empty_string(): void {
		$_REQUEST['empty_scalar'] = '';
		self::assertTrue(Request::getBool('empty_scalar', true));
		self::assertSame(1, Request::getInt('empty_scalar', 1));
		self::assertSame(1.0, Request::getFloat('empty_scalar', 1.0));

		$_REQUEST['empty_scalar'] = '   ';
		self::assertSame(1, Request::getInt('empty_scalar', 1));
	}

	public function test_getX_throws_missing_exception_for_empty_string_without_default(): void {
		$_REQUEST['empty_scalar'] = '';
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('No request variable or empty string for index "empty_scalar"');
		Request::getInt('empty_scalar');
	}

	#[TestWith(['yes', true])]
	#[TestWith(['1', true])]
	#[TestWith(['TRUE', true])]
	#[TestWith(['on', true])]
	#[TestWith(['no', false])]
	#[TestWith(['0', false])]
	#[TestWith(['FALSE', false])]
	#[TestWith(['off', false])]
	public function test_getBool_aliases(string $input, bool $expected): void {
		$_REQUEST['bool_alias'] = $input;
		self::assertSame($expected, Request::getBool('bool_alias'));
	}

	//------------------------------------------------------------------------

	public function test_getInt(): void {
		// An index that exists, with default
		self::assertSame(2, Request::getInt('int', 3));
		// An index that exists, no default
		self::assertSame(2, Request::getInt('int'));
		// An index that doesn't exist, with default
		self::assertSame(3, Request::getInt('noexist', 3));
	}

	public function test_getInt_exception_missing(): void {
		// An index that doesn't exist, no default
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('No request variable or empty string for index "noexist"');
		Request::getInt('noexist');
	}

	#[TestWith(['00042', 42])]
	#[TestWith(['-00042', -42])]
	#[TestWith(['+00042', 42])]
	#[TestWith(['000', 0])]
	#[TestWith(['-000', 0])]
	#[TestWith(['  00042  ', 42])]
	public function test_getInt_accepts_leading_zeros(string $input, int $expected): void {
		$_REQUEST['padded_int'] = $input;
		self::assertSame($expected, Request::getInt('padded_int'));
	}

	#[TestWith(['2 ships'])]
	#[TestWith(['1.5'])]
	#[TestWith(['9223372036854775808'])] // bigger than max 64-bit signed int
	public function test_getInt_exception_not_int(string $input): void {
		$_REQUEST['invalid_int'] = $input;
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Value has the wrong type for index `invalid_int`: ' . var_export($input, true));
		Request::getInt('invalid_int');
	}

	//------------------------------------------------------------------------

	public function test_getFloat(): void {
		// An index that exists, with default
		self::assertSame(3.14, Request::getFloat('float', 2.0));
		// An index that exists, no default
		self::assertSame(3.14, Request::getFloat('float'));
		// An index that doesn't exist, with default
		self::assertSame(3.14, Request::getFloat('noexist', 3.14));
	}

	public function test_getFloat_exception_missing(): void {
		// An index that doesn't exist, no default
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('No request variable or empty string for index "noexist"');
		Request::getFloat('noexist');
	}

	public function test_getFloat_exception_not_numeric(): void {
		$_REQUEST['invalid_float'] = '3.14 hours';
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Value has the wrong type for index `invalid_float`: \'3.14 hours\'');
		Request::getFloat('invalid_float');
	}

	//------------------------------------------------------------------------

	public function test_getArray(): void {
		// An index that exists, with default
		self::assertSame(['a', 'b', 'c'], Request::getArray('array_str', []));
		// An index that exists, no default
		self::assertSame(['a', 'b', 'c'], Request::getArray('array_str'));
		// An index that doesn't exist, with default
		self::assertSame(['a'], Request::getArray('noexist', ['a']));
	}

	public function test_getArray_exception_missing(): void {
		// An index that doesn't exist, no default
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('No request variable "noexist"');
		Request::getArray('noexist');
	}

	public function test_getArray_exception_wrong_key_type(): void {
		// If the array has non-integer keys
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIsOrContains('Array key [array_str_keys] must be a array<int, string>, got array');
		Request::getArray('array_str_keys');
	}

	public function test_getArray_exception_not_array(): void {
		$_REQUEST['invalid_array'] = 'not an array';
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Array key [invalid_array] must be a array<int, string>, got string: \'not an array\'');
		Request::getArray('invalid_array');
	}

	public function test_getArray_exception_item_not_string(): void {
		$_REQUEST['invalid_array_item'] = ['string', 2];
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIsOrContains('Array key [invalid_array_item] must be a array<int, string>, got array');
		Request::getArray('invalid_array_item');
	}

	//------------------------------------------------------------------------

	public function test_getIntArray(): void {
		// An index that exists, with default
		self::assertSame([1, 2, 3], Request::getIntArray('array_int', []));
		// An index that exists, no default
		self::assertSame([1, 2, 3], Request::getIntArray('array_int'));
		// An index that doesn't exist, with default
		self::assertSame([1], Request::getIntArray('noexist', [1]));
	}

	public function test_getIntArray_exception_missing(): void {
		// An index that doesn't exist, no default
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('No request variable "noexist"');
		Request::getIntArray('noexist');
	}

	public function test_getIntArray_exception_wrong_key_type(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIsOrContains('Array key [array_str_keys] must be a array<int, mixed>, got array');
		Request::getIntArray('array_str_keys');
	}

	public function test_getIntArray_exception_item_not_integer(): void {
		$_REQUEST['invalid_int_array'] = ['one'];
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Value is not int for index `invalid_int_array` at key `0`: \'one\'');
		Request::getIntArray('invalid_int_array');
	}

	//------------------------------------------------------------------------

	public function test_get(): void {
		// An index that exists, with default
		self::assertSame('ing', Request::get('str', 'foo'));
		// An index that exists, no default
		self::assertSame('ing', Request::get('str'));
		// An index that exists, with whitespace padding that gets trimmed
		self::assertSame('ing', Request::get('str_padded'));
		// An index that doesn't exist, with default
		self::assertSame('foo', Request::get('noexist', 'foo'));
		// Defaults are treated like request values and trimmed.
		self::assertSame('foo', Request::get('noexist', '  foo  '));
	}

	public function test_get_exception_missing(): void {
		// An index that doesn't exist, no default
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('No request variable "noexist"');
		Request::get('noexist');
	}

	public function test_get_exception_not_string(): void {
		$_REQUEST['invalid_string'] = 1;
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Array key [invalid_string] must be a string, got int: 1');
		Request::get('invalid_string');
	}

	//------------------------------------------------------------------------

	public function test_getVar(): void {
		$this->setVar(['var:str' => 'ing']);
		// An index that exists in var but not request, no default
		self::assertSame('ing', Request::getVar('var:str'));
		// An index that exists in var but not request, with default
		self::assertSame('ing', Request::getVar('var:str', 'foo'));
	}

	public function test_getVar_no_var(): void {
		$this->setVar([]);
		// An index that exists in request but not var, no default
		self::assertSame('ing', Request::getVar('str'));
		// An index that exists in request but not var, with default
		self::assertSame('ing', Request::getVar('str', 'foo'));
		// An index neither in request nor var, with default
		self::assertSame('foo', Request::getVar('noexist', 'foo'));
	}

	public function test_getVar_exception_no_default(): void {
		$this->setVar([]);
		// An index that doesn't exist in request or var, no default
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('No request variable "noexist"');
		Request::getVar('noexist');
	}

	public function test_getVar_exception_index_in_both(): void {
		$this->setVar(['str' => 'ing:var']);
		// An index that exists in both var and request, with different values
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Index "str" inconsistent between $var and $_REQUEST!');
		Request::getVar('str');
	}

	public function test_getVar_exception_not_string(): void {
		$this->setVar(['invalid_session_string' => 1]);
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Array key [invalid_session_string] must be a string, got int: 1');
		Request::getVar('invalid_session_string');
	}

	public function test_getVar_index_same_in_both(): void {
		$this->setVar(['str' => 'ing']);
		// An index that exists in both var and request, with the same value
		self::assertSame('ing', Request::getVar('str'));
	}

	//------------------------------------------------------------------------

	public function test_getVarInt(): void {
		$this->setVar(['var:int' => 2]);
		// An index that exists in var but not request, no default
		self::assertSame(2, Request::getVarInt('var:int'));
		// An index that exists in var but not request, with default
		self::assertSame(2, Request::getVarInt('var:int', 3));
	}

	public function test_getVarInt_no_var(): void {
		$this->setVar([]);
		// An index that exists in request but not var, no default
		self::assertSame(2, Request::getVarInt('int'));
		// An index that exists in request but not var, with default
		self::assertSame(2, Request::getVarInt('int', 3));
		// An index neither in request nor var, with default
		self::assertSame(3, Request::getVarInt('noexist', 3));
	}

	public function test_getVarInt_exception_no_default(): void {
		$this->setVar([]);
		// An index that doesn't exist in request or var, no default
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('No request variable or empty string for index "noexist"');
		Request::getVarInt('noexist');
	}

	public function test_getVarInt_exception_index_in_both(): void {
		$this->setVar(['int' => 3]);
		// An index that exists in both var and request, with different values
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Index "int" inconsistent between $var and $_REQUEST!');
		Request::getVarInt('int');
	}

	public function test_getVarInt_exception_not_int(): void {
		$this->setVar(['invalid_session_int' => '1']);
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Array key [invalid_session_int] must be a int, got string: \'1\'');
		Request::getVarInt('invalid_session_int');
	}

	public function test_getVarInt_index_same_in_both(): void {
		$this->setVar(['int' => 2]);
		// An index that exists in both var and request, with the same value
		self::assertSame(2, Request::getVarInt('int'));
	}

	//------------------------------------------------------------------------

	public function test_getVarIntArray(): void {
		$this->setVar(['var:array_int' => [1, 2, 3]]);
		// An index that exists in var but not request, no default
		self::assertSame([1, 2, 3], Request::getVarIntArray('var:array_int'));
		// An index that exists in var but not request, with default
		self::assertSame([1, 2, 3], Request::getVarIntArray('var:array_int', []));
	}

	public function test_getVarIntArray_no_var(): void {
		$this->setVar([]);
		// An index that exists in request but not var, no default
		self::assertSame([1, 2, 3], Request::getVarIntArray('array_int'));
		// An index that exists in request but not var, with default
		self::assertSame([1, 2, 3], Request::getVarIntArray('array_int', []));
		// An index neither in request nor var, with default
		self::assertSame([1], Request::getVarIntArray('noexist', [1]));
	}

	public function test_getVarIntArray_exception_no_default(): void {
		$this->setVar([]);
		// An index that doesn't exist in request or var, no default
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('No request variable "noexist"');
		Request::getVarIntArray('noexist');
	}

	public function test_getVarIntArray_exception_index_in_both(): void {
		$this->setVar(['array_int' => [4, 5, 6]]);
		// An index that exists in both var and request, with different values
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Index "array_int" inconsistent between $var and $_REQUEST!');
		Request::getVarIntArray('array_int');
	}

	#[TestWith(['not an array'])]
	#[TestWith([[1, '2']])]
	#[TestWith([['zero' => 1]])]
	public function test_getVarIntArray_exception_not_int_array(mixed $value): void {
		$this->setVar(['invalid_session_int_array' => $value]);
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIsOrContains('Array key [invalid_session_int_array] must be a array<int, int>');
		Request::getVarIntArray('invalid_session_int_array');
	}

	public function test_getVarIntArray_index_same_in_both(): void {
		$this->setVar(['array_int' => [1, 2, 3]]);
		// An index that exists in both var and request, with the same value
		self::assertSame([1, 2, 3], Request::getVarIntArray('array_int'));
	}

}
