<?php declare(strict_types=1);

use DG\Fio\{Accounts, FioException};
use Tester\Assert;

require __DIR__ . '/bootstrap.php';


test('a single FIO_TOKEN works without naming the account', function () {
	$accounts = Accounts::fromEnvironment(['FIO_TOKEN' => ' abc ', 'FIO_ALLOW_PAYMENTS' => '1', 'PATH' => '/bin']);
	Assert::same(['default'], $accounts->getNames());
	Assert::same('default', $accounts->resolve(null));
	Assert::true($accounts->arePaymentsAllowed('default'));
	Assert::same([], $accounts->getWarnings());
});


test('named accounts', function () {
	$accounts = Accounts::fromEnvironment(['FIO_TOKEN_FIRMA' => 'a', 'FIO_TOKEN' => 'b', 'FIO_TOKEN_Osobni_2' => 'c']);
	Assert::same(['default', 'firma', 'osobni_2'], $accounts->getNames());
	Assert::same(['firma', 'osobni'], Accounts::fromEnvironment(['FIO_TOKEN_OSOBNI' => 'b', 'FIO_TOKEN_FIRMA' => 'a'])->getNames());
	Assert::same('firma', $accounts->resolve(' FIRMA '));
	Assert::exception(fn() => $accounts->resolve(null), FioException::class, 'Several Fio accounts%a%default, firma, osobni_2.');
	Assert::exception(fn() => $accounts->resolve('x'), FioException::class, "Unknown Fio account 'x'%a%");
	Assert::false($accounts->arePaymentsAllowed('firma'));

	// an empty FIO_TOKEN next to named ones is no account
	Assert::same('firma', Accounts::fromEnvironment(['FIO_TOKEN' => '', 'FIO_TOKEN_FIRMA' => 'a'])->resolve(null));
});


test('payments allowed by name', function () {
	$env = ['FIO_TOKEN_FIRMA' => 'a', 'FIO_TOKEN_OSOBNI' => 'b'];
	$allowed = static fn(string $value) => array_map(
		Accounts::fromEnvironment($env + ['FIO_ALLOW_PAYMENTS' => $value])->arePaymentsAllowed(...),
		['firma', 'osobni'],
	);
	Assert::same([true, true], $allowed('1'));
	Assert::same([false, false], $allowed('0'));
	Assert::same([false, false], $allowed(''));
	Assert::same([false, false], $allowed('true'));
	Assert::same([true, false], $allowed('Firma'));
	Assert::same([true, true], $allowed('firma, osobni,'));

	Assert::same(
		["FIO_ALLOW_PAYMENTS contains an unknown account 'frima'."],
		Accounts::fromEnvironment($env + ['FIO_ALLOW_PAYMENTS' => 'frima'])->getWarnings(),
	);
});


test('an empty named token does not make the other account the default one', function () {
	$accounts = Accounts::fromEnvironment(['FIO_TOKEN_FIRMA' => '', 'FIO_TOKEN_OSOBNI' => 'b']);
	Assert::exception(fn() => $accounts->resolve(null), FioException::class, 'Several Fio accounts%a%');
	Assert::exception(fn() => $accounts->getClient('firma'), FioException::class, "The token of the Fio account 'firma' is empty%a%");
	Assert::same(["The token of the account 'firma' is empty."], $accounts->getWarnings());
});


test('a wrong configuration is reported when used', function () {
	$cases = [
		'FIO_TOKEN is not set%a%' => [],
		'Invalid variable FIO_TOKEN_1:%a%' => ['FIO_TOKEN_1' => 'secret', 'FIO_TOKEN_OSOBNI' => 'b'],
		'Invalid variable FIO_TOKEN_:%a%' => ['FIO_TOKEN_' => 'secret'],
		"The account name 'default' is configured twice%a%" => ['FIO_TOKEN' => 'secret', 'FIO_TOKEN_DEFAULT' => 'b'],
		"The account name 'firma' is configured twice%a%" => ['FIO_TOKEN_FIRMA' => 'secret', 'FIO_TOKEN_firma' => 'b'],
	];
	foreach ($cases as $message => $env) {
		$accounts = Accounts::fromEnvironment($env);
		$e = Assert::exception(fn() => $accounts->resolve('firma'), FioException::class, $message);
		Assert::notContains('secret', $e->getMessage());
		Assert::count(1, $accounts->getWarnings());
	}
});
