<?php declare(strict_types=1);

use DG\Fio\{Accounts, FioException, Secrets};
use Tester\Assert;

require __DIR__ . '/bootstrap.php';


/**
 * @param  array<string, string>  $files
 */
function createSecrets(array $files): string
{
	$dir = sys_get_temp_dir() . '/fio-mcp-secrets-' . bin2hex(random_bytes(8));
	mkdir($dir);
	foreach ($files as $name => $content) {
		file_put_contents("$dir/$name", $content);
	}
	return $dir;
}


test('secrets become variables of named accounts', function () {
	$variables = Secrets::read(createSecrets([
		'fio_token_osobni' => "abc\n",
		'fio_token_bytesea' => 'def',
		'fio_tokens' => 'x',
		'smtp_password' => 'y',
	]));
	Assert::same(['FIO_TOKEN_BYTESEA' => 'def', 'FIO_TOKEN_OSOBNI' => 'abc'], $variables);
	Assert::same(['bytesea', 'osobni'], Accounts::fromEnvironment($variables)->getNames());
	Assert::same(['FIO_TOKEN' => 'ghi'], Secrets::read(createSecrets(['fio_token' => 'ghi'])));
});


test('no secrets', function () {
	Assert::same([], Secrets::read(__DIR__ . '/missing'));
});


test('an unreadable secret is reported, not skipped', function () {
	$dir = createSecrets(['fio_token_osobni' => 'abc']);
	mkdir("$dir/fio_token_bytesea");
	Assert::exception(fn() => Secrets::read($dir), FioException::class, 'Cannot read the secret %a%/fio_token_bytesea,%a%');
});
