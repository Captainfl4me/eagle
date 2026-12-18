<?php

namespace Tests\Unit;

use App\Services\WoobClient;
use App\Services\WoobException;
use InvalidArgumentException;
use Tests\TestCase;

class WoobClientTest extends TestCase
{
    /**
     * Build a client whose process runner is a recording fake.
     *
     * @param  array{stdout?: string, stderr?: string, exitCode?: int}  $result
     * @param  array<string, mixed>  $captured  populated by-ref when the runner fires
     */
    private function clientWithRunner(?callable $runner, array $result, ?array &$captured): WoobClient
    {
        $captured = [];
        $wrapped = function (string $command, array $env, int $timeout, int $maxOutput) use (&$captured, $runner, $result) {
            $captured = ['command' => $command, 'env' => $env, 'timeout' => $timeout, 'maxOutput' => $maxOutput];
            if (isset($env['WOOB_BACKENDS'])) {
                $captured['workdir'] = dirname($env['WOOB_BACKENDS']);
                $captured['ini'] = is_file($env['WOOB_BACKENDS']) ? file_get_contents($env['WOOB_BACKENDS']) : null;
                $captured['ini_perms'] = is_file($env['WOOB_BACKENDS']) ? substr(sprintf('%o', fileperms($env['WOOB_BACKENDS'])), -4) : null;
                $captured['dir_perms'] = substr(sprintf('%o', fileperms($captured['workdir'])), -4);
            }
            if (is_callable($runner)) {
                return $runner($command, $env, $timeout, $maxOutput);
            }

            return array_merge(['stdout' => '[]', 'stderr' => '', 'exitCode' => 0], $result);
        };

        return new WoobClient(binary: 'boobank', timeout: 7, maxOutput: 1024, maxOperations: 0, runner: \Closure::fromCallable($wrapped));
    }

    public function test_history_builds_escaped_command_with_isolated_workdir_and_parses_json()
    {
        $client = $this->clientWithRunner(null, [
            'stdout' => json_encode([['id' => 'op1', 'date' => '2026-01-05', 'amount' => -12.5, 'label' => 'CARD PAYMENT']]),
        ], $captured);

        $ops = $client->history('12345', 'cragr', ['login' => 'jane', 'password' => 's3cret'], 'eagle7');

        // Every argument is shell-escaped; the account ref uses the per-sync instance name.
        $this->assertSame("'boobank' 'history' '12345@eagle7' '--count' '0' '-f' 'json'", $captured['command']);
        // Credentials go into a temp backends file passed via WOOB_BACKENDS, never on the command line.
        $this->assertArrayHasKey('WOOB_BACKENDS', $captured['env']);
        $this->assertStringNotContainsString('s3cret', $captured['command']);
        $this->assertStringContainsString('[eagle7]', $captured['ini']);
        $this->assertStringContainsString('_module = cragr', $captured['ini']);
        $this->assertStringContainsString('login = jane', $captured['ini']);
        $this->assertStringContainsString('password = s3cret', $captured['ini']);
        // Restrictive permissions on the temp dir and INI file.
        $this->assertSame('0700', $captured['dir_perms']);
        $this->assertSame('0600', $captured['ini_perms']);
        // Timeout / output cap are forwarded to the runner.
        $this->assertSame(7, $captured['timeout']);
        $this->assertSame(1024, $captured['maxOutput']);
        // JSON output parsed.
        $this->assertSame('op1', $ops[0]['id']);
        // Temp workdir is wiped after the run.
        $this->assertDirectoryDoesNotExist($captured['workdir']);
    }

    public function test_history_operation_cap_comes_from_the_woob_config_by_default()
    {
        // Slow modules need ~0.7s per fetched operation, so the default cap
        // must stay bounded (config: services.woob.max_operations).
        $captured = [];
        $client = new WoobClient(timeout: 7, maxOutput: 1024, runner: \Closure::fromCallable(
            function (string $command, array $env) use (&$captured) {
                $captured['command'] = $command;

                return ['stdout' => '[]', 'stderr' => '', 'exitCode' => 0];
            }
        ));

        $client->history('12345', 'cragr', null, 'eagle7');

        $cap = (string) config('services.woob.max_operations');
        $this->assertStringContainsString("'--count' '".$cap."'", $captured['command']);
        $this->assertSame(200, (int) $cap);
    }

    public function test_null_credentials_fall_back_to_host_woob_config()
    {
        $client = $this->clientWithRunner(null, [], $captured);

        $client->history('12345', 'cragr', null, 'eagle7');

        $this->assertArrayNotHasKey('WOOB_BACKENDS', $captured['env']);
        $this->assertArrayNotHasKey('ini', $captured);
    }

    public function test_unified_woob_binary_uses_the_bank_subcommand()
    {
        $client = new WoobClient(binary: '/usr/bin/woob', timeout: 7, maxOutput: 1024, maxOperations: 0, runner: \Closure::fromCallable(
            function (string $command, array $env) use (&$captured) {
                $captured = ['command' => $command, 'env' => $env];

                return ['stdout' => '[]', 'stderr' => '', 'exitCode' => 0];
            }
        ));

        $client->history('12345', 'cragr', ['login' => 'jane', 'password' => 's3cret'], 'eagle7');

        $this->assertSame("'/usr/bin/woob' 'bank' 'history' '12345@eagle7' '--count' '0' '-f' 'json'", $captured['command']);
        $this->assertArrayHasKey('WOOB_BACKENDS', $captured['env']);
    }

    public function test_list_modules_parses_the_numbered_text_list()
    {
        $client = $this->clientWithRunner(null, [
            'stdout' => "There is currently no configured backend for bank\n\nAvailable modules:\n 1) [ ] ing                ING bank\n 2) [x] cragr              Credit Agricole\n",
        ], $captured);

        $modules = $client->listModules();

        $this->assertSame('cragr', $modules[0]['name']);
        $this->assertSame('Credit Agricole', $modules[0]['description']);
        $this->assertSame('ing', $modules[1]['name']);
        $this->assertSame('ING bank', $modules[1]['description']);
    }

    public function test_list_accounts_normalizes_the_account_id()
    {
        $client = $this->clientWithRunner(null, [
            'stdout' => json_encode([
                ['id' => '73941722595@eagle_preview', 'label' => 'Checking', 'balance' => 1520.5, 'currency' => 'EUR'],
            ]),
        ], $captured);

        $accounts = $client->listAccounts('cragr', ['login' => 'jane', 'password' => 's3cret']);

        $this->assertSame('73941722595', $accounts[0]['account_id']);
        $this->assertSame('Checking', $accounts[0]['label']);
    }

    public function test_non_zero_exit_throws_and_redacts_credentials_from_output()
    {
        $client = $this->clientWithRunner(null, [
            'stderr' => 'Login failed for jane / s3cret',
            'exitCode' => 1,
        ], $captured);

        try {
            $client->history('12345', 'cragr', ['login' => 'jane', 'password' => 's3cret'], 'eagle7');
            $this->fail('Expected WoobException');
        } catch (WoobException $e) {
            $this->assertStringContainsString('***', $e->getMessage());
            $this->assertStringNotContainsString('s3cret', $e->getMessage());
        }
    }

    public function test_exit_127_reports_missing_woob_binary()
    {
        $client = $this->clientWithRunner(null, ['stderr' => 'not found', 'exitCode' => 127], $captured);

        $this->expectException(WoobException::class);
        $this->expectExceptionMessageMatches('/install woob/');
        $client->history('12345', 'cragr', null, 'eagle7');
    }

    public function test_invalid_json_output_throws()
    {
        [$client] = [$this->clientWithRunner(null, ['stdout' => '<html>not json</html>'], $captured)];

        $this->expectException(WoobException::class);
        $this->expectExceptionMessageMatches('/parse woob JSON/');
        $client->history('12345', 'cragr', null, 'eagle7');
    }

    public function test_backend_crash_with_exit_zero_surfaces_the_woob_bug_line()
    {
        // woob exits 0 with empty stdout when a backend crashes, and prints
        // "Bug(...)" on stderr (e.g. a module's XPath no longer matches the site).
        $client = $this->clientWithRunner(null, [
            'stdout' => '',
            'stderr' => "=== [100%] All modules are up-to-date.\nBug(eagle_preview): Unable to find element //div[@data-sidebar-accounts-category] Use --debug option to print backtraces\n",
            'exitCode' => 0,
        ], $captured);

        try {
            $client->history('12345', 'cragr', null, 'eagle7');
            $this->fail('Expected WoobException');
        } catch (WoobException $e) {
            $this->assertStringContainsString('Unable to find element', $e->getMessage());
            $this->assertStringNotContainsString('Could not parse woob JSON output', $e->getMessage());
        }
    }

    public function test_option_like_and_invalid_ids_are_rejected()
    {
        $client = $this->clientWithRunner(null, [], $captured);

        $this->expectException(InvalidArgumentException::class);
        $client->history('-rf /', 'cragr', null, 'eagle7');
    }

    public function test_invalid_backend_name_is_rejected()
    {
        $client = $this->clientWithRunner(null, [], $captured);

        $this->expectException(InvalidArgumentException::class);
        $client->history('12345', 'bad;rm -rf', null, 'eagle7');
    }

    public function test_credential_option_names_are_validated_against_ini_injection()
    {
        $client = $this->clientWithRunner(null, [], $captured);

        $this->expectException(InvalidArgumentException::class);
        $client->history('12345', 'cragr', ["evil\n[other]" => 'x'], 'eagle7');
    }

    public function test_real_missing_binary_surfaces_a_friendly_error()
    {
        $client = new WoobClient(binary: '/nonexistent/boobank-xyz', timeout: 5, maxOutput: 1024);

        $this->expectException(WoobException::class);
        $this->expectExceptionMessageMatches('/woob/');
        $client->history('12345', 'cragr', null, 'eagle7');
    }

    public function test_list_modules_parses_and_sorts_module_list_without_workdir()
    {
        $client = $this->clientWithRunner(null, [
            'stdout' => json_encode([
                ['name' => 'ing', 'description' => 'ING bank'],
                ['name' => 'cragr', 'description' => 'Credit Agricole'],
                ['description' => 'no name, skipped'],
            ]),
        ], $captured);

        $modules = $client->listModules();

        $this->assertSame('cragr', $modules[0]['name']);
        $this->assertSame('Credit Agricole', $modules[0]['description']);
        $this->assertSame('ing', $modules[1]['name']);
        // First variant tried, JSON formatter requested, no credentials → no isolated backends file.
        $this->assertStringContainsString("'backends' 'list-modules' '-f' 'json'", $captured['command']);
        $this->assertArrayNotHasKey('WOOB_BACKENDS', $captured['env']);
    }

    public function test_list_modules_falls_back_to_other_subcommand_variants()
    {
        $runner = function (string $command) {
            if ($command === "'boobank' 'modules' '-f' 'json'") {
                return ['stdout' => json_encode([['name' => 'cragr', 'description' => '']]), 'stderr' => '', 'exitCode' => 0];
            }

            return ['stdout' => '', 'stderr' => 'unknown command', 'exitCode' => 1];
        };
        $client = $this->clientWithRunner($runner, [], $captured);

        $modules = $client->listModules();

        $this->assertSame('cragr', $modules[0]['name']);
    }

    public function test_list_modules_throws_when_no_variant_works()
    {
        $client = $this->clientWithRunner(null, ['stderr' => 'unknown command', 'exitCode' => 1], $captured);

        $this->expectException(WoobException::class);
        $client->listModules();
    }
}
