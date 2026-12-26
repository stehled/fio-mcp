<?php declare(strict_types=1);

// Command run by Supergateway for every HTTP session: the stdio server, always read-only, with tokens
// from Docker secrets. They are set only inside this process, the gateway never sees them.
// With --check it only verifies the configuration, so a mistake stops the container at the start.

ini_set('display_errors', 'stderr');

require __DIR__ . '/../vendor/autoload.php';

use DG\Fio\Accounts;
use DG\Fio\FioException;
use DG\Fio\Secrets;

putenv('FIO_READ_ONLY=1');
putenv('FIO_ALLOW_PAYMENTS=0');

try {
	foreach (Secrets::read('/run/secrets') as $variable => $token) {
		putenv("$variable=$token");
	}
} catch (FioException $e) {
	fwrite(STDERR, '[fio] ERROR: ' . $e->getMessage() . "\n");
	exit(1);
}

if (in_array('--check', $argv, true)) {
	$accounts = Accounts::fromEnvironment(getenv());
	foreach ($accounts->getWarnings() as $warning) {
		fwrite(STDERR, "[fio] ERROR: $warning\n");
	}
	if ($accounts->getWarnings()) {
		exit(1);
	}
	fwrite(STDERR, '[fio] Connected accounts: ' . implode(', ', $accounts->getNames()) . "\n");
	exit;
}

require __DIR__ . '/../server.php';
