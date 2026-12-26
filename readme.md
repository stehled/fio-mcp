Fio MCP Server
==============

MCP server pro [API Fio banky](https://www.fio.cz/bankovni-sluzby/api-bankovnictvi).

Propojte svého AI asistenta s bankovním účtem. Zeptejte se, kdo vám tento měsíc zaplatil,
jestli už přišla platba za fakturu s daným variabilním symbolem, nebo nechte asistenta
připravit platbu. Platba se v bance jen zařadí do dávky a odejde teprve ve chvíli, kdy ji
sami autorizujete v internetovém bankovnictví nebo v aplikaci.


Požadavky
---------

- PHP 8.2+
- ext-curl, ext-mbstring, ext-simplexml, ext-xmlwriter
- API token k účtu u Fio banky


Získání tokenu
--------------

V internetovém bankovnictví otevřete **Nastavení > API** a přidejte nový token:

- pro čtení pohybů stačí oprávnění **Sledování účtu**,
- pro odesílání plateb je potřeba **Sledování účtu a zadávání příkazů**.

Token platí pro jeden účet, nejdéle 180 dní, a začne fungovat zhruba 5 minut po vytvoření.
Kdo token zná, vidí pohyby na účtu, proto s ním zacházejte jako s heslem.


Instalace
---------

```shell
git clone https://github.com/dg/fio-mcp
cd fio-mcp
composer install
```

Nebo bez PHP a Composeru jako [Docker image](#docker).


Konfigurace
-----------

| Proměnná             | Popis |
|----------------------|-------|
| `FIO_TOKEN`          | API token k účtu (povinné, pokud nepoužijete `FIO_TOKEN_<JMÉNO>`) |
| `FIO_TOKEN_<JMÉNO>`  | API token dalšího pojmenovaného účtu, viz [Více účtů](#více-účtů) |
| `FIO_READ_ONLY`      | `1` zpřístupní jen čtení: nástroje pro platby server vůbec nenabízí a `FIO_ALLOW_PAYMENTS` ignoruje |
| `FIO_ALLOW_PAYMENTS` | `1` povolí odesílání plateb ze všech účtů, seznam jmen (`firma,osobni`) jen z uvedených; bez něj server platby odmítá |

Hotová konfigurace je v souboru [.mcp.json.example](.mcp.json.example). Zkopírujte ho, doplňte
absolutní cestu k `server.php` a token, a pokud chcete odesílat platby, přepište
`FIO_ALLOW_PAYMENTS` na `"1"`. Kam soubor patří, záleží na nástroji:

| Nástroj        | Umístění |
|----------------|----------|
| Claude Code    | `.mcp.json` v kořeni projektu |
| Claude Desktop | obsah vložte do `claude_desktop_config.json` (Windows: `%APPDATA%\Claude\`, macOS: `~/Library/Application Support/Claude/`) |
| Cursor         | `.cursor/mcp.json` v projektu, nebo `~/.cursor/mcp.json` pro všechny projekty |
| Gemini CLI     | `.gemini/settings.json` v projektu, nebo `~/.gemini/settings.json` |
| Windsurf       | `~/.codeium/windsurf/mcp_config.json` |

VS Code (Copilot) používá klíč `servers` a umí si token vyžádat při spuštění, takže nemusí
ležet v souboru. Do `.vscode/mcp.json`:

```json
{
	"inputs": [
		{"type": "promptString", "id": "fio-token", "description": "Fio API token", "password": true}
	],
	"servers": {
		"fio": {
			"type": "stdio",
			"command": "php",
			"args": ["/cesta/k/fio-mcp/server.php"],
			"env": {
				"FIO_TOKEN": "${input:fio-token}",
				"FIO_ALLOW_PAYMENTS": "0"
			}
		}
	}
}
```

OpenAI Codex CLI má konfiguraci v TOML, do `~/.codex/config.toml`:

```toml
[mcp_servers.fio]
command = "php"
args = ["/cesta/k/fio-mcp/server.php"]
env = { FIO_TOKEN = "vas-64-znakovy-token", FIO_ALLOW_PAYMENTS = "0" }
```

**Soubor s tokenem nikdy necommitujte.** Pokud konfiguraci ukládáte do projektu, přidejte ji
do `.gitignore`.


Více účtů
---------

Token platí vždy pro jeden účet. Chcete-li připojit víc účtů, přidejte pro každý proměnnou
`FIO_TOKEN_<JMÉNO>`:

```json
"env": {
	"FIO_TOKEN_FIRMA": "token-firemniho-uctu",
	"FIO_TOKEN_OSOBNI": "token-osobniho-uctu",
	"FIO_ALLOW_PAYMENTS": "firma"
}
```

Účty se pak jmenují `firma` a `osobni`. Jméno začíná písmenem, obsahuje jen písmena bez diakritiky,
číslice a podtržítka a na velikosti písmen nezáleží. Účet ze samotného `FIO_TOKEN` se jmenuje
`default`.

Asistent vybírá účet parametrem `fioAccount`. Pokud je účtů víc a žádný neuvede, server volání
odmítne, takže platba nikdy neodejde z účtu, který nikdo nevybral.


Docker
------

Hotový image pro amd64 i arm64 se sestavuje při každé změně větve `master`:

```shell
docker pull ghcr.io/stehled/fio-mcp:dev
```

Tag `dev` je vždy nejnovější sestavení, tag `sha-…` jedno konkrétní, které se už nezmění.
Konfigurace MCP klienta pak vypadá takto:

```json
{
	"mcpServers": {
		"fio": {
			"command": "docker",
			"args": [
				"run", "--rm", "-i",
				"-v", "fio-mcp:/data",
				"-e", "FIO_TOKEN",
				"-e", "FIO_ALLOW_PAYMENTS",
				"ghcr.io/stehled/fio-mcp:dev"
			],
			"env": {
				"FIO_TOKEN": "vas-64-znakovy-token",
				"FIO_ALLOW_PAYMENTS": "0"
			}
		}
	}
}
```

Každou proměnnou z `env` je potřeba uvést i v `args` za `-e`, tedy i každý `FIO_TOKEN_<JMÉNO>`.
Píše se jen její jméno, takže token není vidět v seznamu procesů.

Svazek `fio-mcp` nevynechávejte. Server si v něm pamatuje odeslané platby a bez něj by po každém
spuštění ztratil ochranu proti dvojímu odeslání.


Vzdálený server přes HTTP
-------------------------

Image s tagem `http-dev` (nebo neměnným `http-sha-…`) zpřístupňuje server přes Streamable HTTP na portu
8000, cesta `/mcp`. Obsahuje [Supergateway](https://github.com/supercorp-ai/supergateway), při startu se
nic nestahuje. Je **jen pro čtení**: nabízí pouze `fio_list_accounts` a `fio_list_transactions`, platby
v něm nejde povolit.

Na serveru stačí `compose.yaml` a soubory s tokeny, jeden pro každý účet:

```yaml
services:
  fio-mcp:
    image: ghcr.io/stehled/fio-mcp:http-dev
    restart: unless-stopped
    ports:
      - "127.0.0.1:8789:8000"
    volumes:
      - fio-mcp:/data
    secrets:
      - fio_token_bytesea
      - fio_token_osobni
    read_only: true
    cap_drop: [ALL]
    security_opt:
      - no-new-privileges:true

volumes:
  fio-mcp:

secrets:
  fio_token_bytesea:
    file: ./secrets/fio_token_bytesea
  fio_token_osobni:
    file: ./secrets/fio_token_osobni
```

Jméno secretu určuje jméno účtu: `fio_token_bytesea` je účet `bytesea`, samotné `fio_token` účet
`default`. Další účet přidáte dalším secretem v obou seznamech. Má přednost před stejnojmennou
proměnnou prostředí.

Server běží jako uživatel 65532 a Compose předává soubory s jejich původními právy, proto mu musí
patřit. Token zadejte až na výzvu, ať nezůstane v historii shellu:

```shell
sudo install -d -m 0711 secrets
for name in bytesea osobni; do
	read -rsp "Token $name: " token; echo
	printf '%s' "$token" | sudo tee "secrets/fio_token_$name" >/dev/null
	sudo chown 65532:65532 "secrets/fio_token_$name"
	sudo chmod 0400 "secrets/fio_token_$name"
done
unset token
docker compose up -d --wait
```

Chybějící, prázdný nebo nečitelný token zastaví kontejner hned při startu, důvod ukáže
`docker compose logs`. Po výměně tokenu spusťte `docker compose up -d --force-recreate`.

`GET /healthz` vrací `ok`, když odpovídá i samotný MCP server. Banky se přitom neptá, takže platnost
tokenů neověřuje. Stejnou kontrolu používá i healthcheck kontejneru.

**Endpoint nemá vlastní přihlašování.** Kdo se dostane na port, vidí pohyby na účtech. Nechte ho proto
dostupný jen na `127.0.0.1` a zvenku k němu pouštějte jen přes reverzní proxy s HTTPS a ověřením uživatele.


Dostupné nástroje
-----------------

### fio_list_accounts

Připojené účty: jméno pro parametr `fioAccount`, číslo účtu, IBAN, měna a zda jsou z něj povolené
platby. Údaje se stáhnou jen poprvé, pak se berou z cache. U účtu, který se nepodaří načíst, je
místo nich chyba.

### fio_list_transactions

Pohyby na účtu za zvolené období. Stáhne celé období najednou a filtruje lokálně.

| Parametr         | Popis |
|------------------|-------|
| `dateFrom`       | první den, `YYYY-MM-DD` (výchozí před 30 dny) |
| `dateTo`         | poslední den včetně (výchozí dnes) |
| `direction`      | `all`, `incoming` (přijaté platby), `outgoing` (odeslané); pohyb s nulovou částkou nepatří ani do jedné skupiny |
| `variableSymbol` | přesný variabilní symbol |
| `counterAccount` | číslo protiúčtu nebo jeho část |
| `text`           | hledá v názvu protiúčtu, zprávě, komentáři a dalších textech |
| `limit`          | kolik nejnovějších pohybů vrátit (výchozí 100, nejvýš 1000) |
| `fioAccount`     | jméno Fio účtu; povinné, je-li jich připojeno víc |

Vrací i číslo účtu, IBAN a účetní zůstatek na začátku a na konci období. Účetní zůstatek
nezahrnuje blokace z plateb kartou, nejde tedy o disponibilní zůstatek.

### fio_send_domestic_payment

Platba na účet v ČR ve tvaru `[předčíslí-]číslo/kód banky`. Číslo účtu se ověřuje kontrolním
součtem, takže překlep se odhalí dřív, než platba odejde.

Příkaz jde vždy v měně Fio účtu, banka nic nepřevádí. Parametr `currency` proto slouží jako
pojistka: když se neshoduje s měnou účtu, platba se odmítne ještě před odesláním. Z účtu v jiné
měně než CZK lze posílat jen na účty u Fio banky.

Parametry: `account`, `amount`, `currency`, `variableSymbol`, `constantSymbol`, `specificSymbol`,
`message` (zpráva pro příjemce), `comment` (vaše poznámka), `date` (splatnost, výchozí dnes),
`paymentType` (`standard` nebo `priority`), `allowDuplicate` (zopakuje platbu odmítnutou jako
duplicitu).

### fio_send_sepa_payment

Europlatba v EUR na IBAN, jen z EUR účtu. Parametry: `iban`, `amount`, `recipientName`, `bic`,
`recipientStreet`, `recipientCity`, `recipientCountry`, `message`, symboly, `comment`, `date`,
`paymentType` (`standard`, `priority`, `instant`), `allowDuplicate`.

Zpráva pro příjemce se dělí do tří řádků po 35 znacích, a to na mezerách, aby se slova
nerozpadla. Pokud se do nich nevejde, platba se odmítne.

### fio_send_foreign_payment

Zahraniční platba na IBAN v měně Fio účtu, třeba v korunách na slovenský účet. Na rozdíl od
europlatby vyžaduje banka BIC, celou adresu příjemce, zprávu pro příjemce (až čtyři řádky po 35
znacích) a platební titul z číselníku Fio (např. `384` služby v oblasti vzdělávání). Parametry:
`iban`, `bic`, `amount`, `currency`, `recipientName`, `recipientStreet`, `recipientCity`,
`recipientCountry`, `message`, `paymentReason`, `charges` (`SHA` každý své, `OUR` vše plátce,
`BEN` vše příjemce), `comment`, `date`, `allowDuplicate`. Zahraniční platby banka zpoplatňuje.

Všechna platební volání mají i parametr `fioAccount`, jméno účtu, ze kterého se platí (povinný,
je-li jich připojeno víc), a vrací shrnutí toho, co banka skutečně dostala, takže dávku v bankovnictví
snadno porovnáte.


Použití z PHP kódu (bez MCP)
----------------------------

Knihovnu lze použít i přímo jako PHP klienta Fio API, nezávisle na MCP a bez proměnných
prostředí. Hodí se pro vlastní skripty, cronjoby nebo integraci do existující aplikace.

```php
use DG\Fio\BankAccount;
use DG\Fio\DomesticPayment;
use DG\Fio\FioClient;

$client = new FioClient('vas-64-znakovy-token');

// Kdo zaplatil fakturu s VS 2024017?
$statement = $client->getTransactions('2024-01-01', '2024-01-31');
foreach ($statement->transactions as $t) {
	if ($t->isIncoming() && $t->variableSymbol === '2024017') {
		echo "$t->date $t->amount $t->currency od $t->counterAccountName\n";
	}
}
echo "Zůstatek: $statement->closingBalance\n";

// Připrav platbu, v bankovnictví pak čeká na autorizaci
$result = $client->sendPayment(new DomesticPayment(
	to: BankAccount::parse('19-2000145399/0800'),
	amount: 1250.50,
	variableSymbol: '2024017',
	message: 'Faktura 2024017',
));
echo $result->isAccepted() ? "Dávka $result->batchId čeká na autorizaci\n" : implode("\n", $result->messages);
```

Chyby Fio API hlásí klient výjimkou `DG\Fio\FioException`, neplatné údaje platby
`InvalidArgumentException`.


Bezpečnost
----------

- **Platby jsou vypnuté**, dokud nenastavíte `FIO_ALLOW_PAYMENTS`. Povolit je lze i jen pro některé účty.
- **Každá platba čeká na autorizaci** v internetovém bankovnictví nebo v aplikaci. Server sám nic
  nezaplatí.
- **Platby z MCP jsou označené**: jejich poznámka ("Vaše označení") začíná `MCP`, takže je
  v dávkách k autorizaci poznáte.
- **Ochrana proti dvojímu odeslání**: stejnou platbu (příjemce, částka, VS, datum) server do
  10 minut odmítne, pokud ji asistent výslovně neoznačí jako záměrné opakování. Hlídá se každý účet
  zvlášť.
- Texty pohybů (názvy protiúčtů, zprávy) píší cizí lidé. Server je asistentovi předává jako
  nedůvěryhodná data a instruuje ho, aby podle nich nikdy neposílal platby.
- Server nepoužívá zarážku "poslední stažení" (`last`, `set-last-id`), takže neovlivní jiné
  programy, které z účtu stahují pohyby stejným tokenem.


Řešení problémů
---------------

| Hlášení | Příčina a řešení |
|---------|------------------|
| FIO_TOKEN is not set | Serveru chybí token, doplňte ho do konfigurace MCP klienta. |
| configured twice, Invalid variable | Dva účty mají stejné jméno, nebo je jméno za `FIO_TOKEN_` neplatné. |
| Several Fio accounts are connected | Je připojeno víc účtů, řekněte asistentovi, který má použít. |
| Sending payments … is disabled | Nastavte `FIO_ALLOW_PAYMENTS` na `1` nebo na jméno účtu a restartujte klienta. |
| one request per token every 30 seconds (HTTP 409) | Fio odmítl dotaz jako příliš častý. Zkuste to znovu za půl minuty. |
| older than 90 days (HTTP 422) | Pohyby starší 90 dní vyžadují dodatečné ověření: v **Nastavení > API** klikněte u tokenu na zámek. Odemčení platí 10 minut. |
| rejected the token (HTTP 500) | Token neexistuje, není aktivní, vypršel, nebo nemá právo zadávat příkazy. |
| a payment in EUR cannot be sent | Měna platby se neshoduje s měnou účtu. Banka nepřevádí, zadejte částku v měně účtu. |
| Fio rejected the payment | Banka příkaz odmítla, důvod je v hlášce. Dávka nevznikla, opravte údaje a pošlete znovu. |
| certificate authority | PHP nezná certifikační autoritu serveru. Nastavte `curl.cainfo` v `php.ini` na aktuální CA bundle. |
| identical payment | Stejná platba už byla odeslána. Ověřte v bankovnictví, zda ji opravdu chcete poslat znovu. |
| unknown whether Fio received the payment | Spojení spadlo během odesílání. Podívejte se do bankovnictví, zda dávka dorazila. |
