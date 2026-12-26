<?php declare(strict_types=1);

namespace DG\Fio;


/**
 * Tokens mounted as files, e.g. Docker secrets /run/secrets/fio_token and /run/secrets/fio_token_<name>.
 */
final class Secrets
{
	/**
	 * Returns the tokens under the names of the environment variables they stand for.
	 * @return array<string, string>
	 * @throws FioException  when a secret cannot be read; skipping it would silently disconnect the account
	 */
	public static function read(string $dir): array
	{
		$variables = [];
		foreach (is_dir($dir) ? (scandir($dir) ?: []) : [] as $name) {
			if (!preg_match('#^fio_token(_.*)?$#Di', $name)) {
				continue;
			}
			$file = "$dir/$name";
			$token = is_file($file) ? @file_get_contents($file) : false; // @ is escalated to exception
			if ($token === false) {
				throw new FioException("Cannot read the secret $file, it must be a file readable by the user of the server.");
			}
			$variables[strtoupper($name)] = trim($token);
		}
		return $variables;
	}
}
