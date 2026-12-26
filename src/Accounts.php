<?php declare(strict_types=1);

namespace DG\Fio;


/**
 * Fio accounts the server is connected to, each with its own token, name and permission to send payments.
 */
final class Accounts
{
	/** name of the account configured by FIO_TOKEN without a suffix */
	public const DefaultName = 'default';

	/** @var array<string, FioClient> */
	private array $clients = [];

	/** @var \Closure(string): FioClient */
	private readonly \Closure $clientFactory;


	/**
	 * @param  ?\Closure(string $token): FioClient  $clientFactory
	 */
	public function __construct(
		/** @var array<string, string> by account name; an empty token is reported when the account is used */
		#[\SensitiveParameter]
		private readonly array $tokens,
		/** @var bool|list<string> payments allowed from all accounts, none, or the named ones */
		private readonly bool|array $allowPayments = false,
		?\Closure $clientFactory = null,
		/** configuration error that makes every account unusable */
		private readonly ?string $error = null,
	) {
		$this->clientFactory = $clientFactory ?? static fn(string $token) => new FioClient($token);
	}


	/**
	 * Reads FIO_TOKEN, FIO_TOKEN_<NAME> and FIO_ALLOW_PAYMENTS. It never throws: an ambiguous configuration
	 * is reported by the first tool call, so the host can show the reason.
	 * @param  array<string, string>  $env
	 */
	public static function fromEnvironment(
		#[\SensitiveParameter]
		array $env,
	): self
	{
		$tokens = [];
		$default = trim($env['FIO_TOKEN'] ?? '');
		if ($default !== '') {
			$tokens[self::DefaultName] = $default;
		}

		foreach ($env as $variable => $token) {
			$variable = (string) $variable;
			if (!str_starts_with($variable, 'FIO_TOKEN_')) {
				continue;
			}
			$name = strtolower(substr($variable, strlen('FIO_TOKEN_')));
			// a name starting with a digit could be mistaken for FIO_ALLOW_PAYMENTS=1, which allows all accounts
			if (!preg_match('#^[a-z][a-z0-9_]*$#D', $name)) {
				return new self(
					[],
					error: "Invalid variable $variable: the account name after FIO_TOKEN_ must start with a letter"
						. ' and contain only letters, digits and underscores.',
				);
			} elseif (isset($tokens[$name])) {
				return new self(
					[],
					error: "The account name '$name' is configured twice"
						. " (names are case-insensitive and FIO_TOKEN is named '" . self::DefaultName . "').",
				);
			}
			$tokens[$name] = trim($token);
		}
		ksort($tokens); // the order of environment variables is random in Docker

		$allow = strtolower(trim($env['FIO_ALLOW_PAYMENTS'] ?? ''));
		return new self($tokens, match ($allow) {
			'1' => true,
			'', '0' => false,
			default => array_values(array_filter(array_map(trim(...), explode(',', $allow)), static fn($name) => $name !== '')),
		});
	}


	/**
	 * Problems of the configuration for the operator.
	 * @return list<string>
	 */
	public function getWarnings(): array
	{
		if ($this->error !== null) {
			return [$this->error];
		} elseif (!$this->tokens) {
			return ['FIO_TOKEN is not set, all tools will fail until it is configured.'];
		}

		$warnings = [];
		foreach ($this->tokens as $name => $token) {
			if ($token === '') {
				$warnings[] = "The token of the account '$name' is empty.";
			}
		}
		foreach (is_array($this->allowPayments) ? $this->allowPayments : [] as $name) {
			if (!isset($this->tokens[$name])) {
				$warnings[] = "FIO_ALLOW_PAYMENTS contains an unknown account '$name'.";
			}
		}
		return $warnings;
	}


	/**
	 * @return list<string>
	 */
	public function getNames(): array
	{
		return array_keys($this->tokens);
	}


	/**
	 * Finds the account name; it can be omitted only when a single account is connected.
	 * @throws FioException
	 */
	public function resolve(?string $name): string
	{
		if ($this->error !== null) {
			throw new FioException($this->error);
		} elseif (!$this->tokens) {
			throw new FioException('FIO_TOKEN is not set. Generate an API token in the Fio internet banking (Settings > API) and put it into the MCP server environment.');
		}

		$names = $this->getNames();
		$name = strtolower(trim((string) $name));
		if ($name === '') {
			return count($names) === 1
				? $names[0]
				: throw new FioException('Several Fio accounts are connected, choose one with fioAccount: ' . implode(', ', $names) . '.');
		}
		return isset($this->tokens[$name])
			? $name
			: throw new FioException("Unknown Fio account '$name'. Connected accounts: " . implode(', ', $names) . '.');
	}


	public function arePaymentsAllowed(string $name): bool
	{
		return is_array($this->allowPayments)
			? in_array($name, $this->allowPayments, true)
			: $this->allowPayments;
	}


	/**
	 * @param  string  $name  as returned by resolve()
	 * @throws FioException
	 */
	public function getClient(string $name): FioClient
	{
		$token = $this->tokens[$name] ?? '';
		if ($token === '') {
			throw new FioException("The token of the Fio account '$name' is empty, set it in the MCP server environment.");
		}
		return $this->clients[$name] ??= ($this->clientFactory)($token);
	}
}
