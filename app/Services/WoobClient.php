<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Thin wrapper around the woob "boobank" CLI.
 *
 * Bank credentials never go on the command line (they would be visible in
 * `ps`): when credentials are provided, a unique temporary woob workdir is
 * created (0700), the backend INI file is written there, and the child
 * process gets WOOB_WORKDIR pointing at it. woob resolves its backends file
 * as WOOB_BACKENDS, else WOOB_WORKDIR/backends, else $XDG_CONFIG_HOME/woob,
 * else $HOME/.config/woob — so each sync is fully isolated per user/account
 * and the temp dir is wiped afterwards. When credentials are null, the
 * host's own woob config is used (CLI-configured setups).
 *
 * The process runner is injectable so tests can fake woob entirely.
 */
class WoobClient
{
    /**
     * @param  string|null  $binary  woob CLI binary (default: config services.woob.binary, "boobank")
     * @param  int|null  $timeout  hard process timeout in seconds (default: services.woob.timeout, 60)
     * @param  int|null  $maxOutput  max bytes of stdout/stderr kept (default: services.woob.max_output, 5 MB)
     * @param  \Closure|null  $runner  fn(string $escapedCommand, array $env, int $timeout, int $maxOutput): array{stdout: string, stderr: string, exitCode: int}
     * @param  string|null  $app  woob application subcommand (e.g. "bank" for the unified woob CLI);
     *                            default: config services.woob.app, auto-detected as "bank" when the binary is "woob"
     * @param  int|null  $maxOperations  hard cap for history operations (0 = unlimited)
     * @param  \Closure|null  $streamRunner  fn(string $escapedCommand, array $env, int $timeout, int $maxOutput, callable $onChunk): array{stderr: string, exitCode: int, stoppedEarly: bool}
     */
    public function __construct(
        private ?string $binary = null,
        private ?int $timeout = null,
        private ?int $maxOutput = null,
        private ?\Closure $runner = null,
        private ?string $app = null,
        private ?int $maxOperations = null,
        private ?\Closure $streamRunner = null,
    ) {
        $this->binary ??= (string) config('services.woob.binary', 'boobank');
        $this->timeout ??= (int) config('services.woob.timeout', 60);
        $this->maxOutput ??= (int) config('services.woob.max_output', 5 * 1024 * 1024);
        $this->app ??= config('services.woob.app')
            ?: (strtolower(basename($this->binary)) === 'woob' ? 'bank' : null);
        $this->maxOperations ??= (int) config('services.woob.max_operations', 200);
    }

    /**
     * List the woob modules installed on the host (for the backend dropdown).
     * Best-effort: tries the known subcommand variants, then throws.
     *
     * @return array<int, array{name: string, description: string}> sorted by name
     */
    public function listModules(): array
    {
        $lastError = null;
        foreach ([['backends', 'list-modules'], ['list-modules'], ['modules']] as $args) {
            try {
                $result = $this->runWoobRaw(array_merge($args, ['-f', 'json']));
            } catch (WoobException $e) {
                $lastError = $e;

                continue;
            }

            // Newer woob prints a numbered text list (" 1) [ ] cragr   Credit Agricole")
            // and ignores -f json for this command; older binaries may print JSON.
            $modules = $this->parseModuleList($result['stdout']);
            if ($modules !== null) {
                usort($modules, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

                return $modules;
            }
        }

        throw $lastError ?? new WoobException('Could not list woob modules.');
    }

    /**
     * Parse a woob module list: JSON array when possible, else the numbered text list.
     *
     * @return array<int, array{name: string, description: string}>|null null when nothing parseable
     */
    private function parseModuleList(string $output): ?array
    {
        $decoded = json_decode($output, true);
        if (is_array($decoded)) {
            $modules = [];
            foreach ($decoded as $entry) {
                if (is_array($entry) && isset($entry['name']) && is_string($entry['name']) && $entry['name'] !== '') {
                    $modules[] = [
                        'name' => $entry['name'],
                        'description' => isset($entry['description']) && is_string($entry['description']) ? $entry['description'] : '',
                    ];
                }
            }

            return $modules;
        }

        // Text format: " 1) [ ] cragr                Credit Agricole"
        if (preg_match_all('/^\s*\d+\)\s*\[[ xX]?\]\s*(\S+)(?:\s+(.*))?$/m', $output, $matches, PREG_SET_ORDER) > 0) {
            return array_map(fn (array $m) => [
                'name' => $m[1],
                'description' => trim($m[2] ?? ''),
            ], $matches);
        }

        return null;
    }

    /**
     * List the accounts of a woob module (boobank ls -f json).
     *
     * @return array<int, array<string, mixed>> accounts, each with a normalized "account_id" key
     */
    public function listAccounts(string $module, ?array $credentials): array
    {
        $accounts = $this->runWoob(['ls', '-f', 'json'], $module, $credentials, 'eagle_preview');

        return array_map(function (array $account) {
            // woob account refs look like "<id>@<backend>" — keep only the id part.
            if (isset($account['id']) && is_string($account['id'])) {
                $account['account_id'] = preg_replace('/@[^@]+$/', '', $account['id']);
            }

            return $account;
        }, array_values(array_filter($accounts, 'is_array')));
    }

    /**
     * Fetch the transaction history of one account (boobank history <id>@<instance> -f json).
     *
     * @return array<int, array<string, mixed>> raw woob operations
     */
    public function history(string $accountId, string $module, ?array $credentials, string $instance): array
    {
        $this->assertSafeId($accountId, 'account id');
        $ref = $accountId.'@'.$instance;

        // woob caps listings at 10 results by default (@defaultcount): pass
        // --count so the whole history is fetched (0 = infinite; sync_since is
        // the intended filter on our side).
        $ops = $this->runWoob([
            'history', $ref, '--count', (string) $this->maxOperations, '-f', 'json',
        ], $module, $credentials, $instance);

        return array_values(array_filter($ops, 'is_array'));
    }

    /**
     * Stream transaction history as JSON lines, importing each operation as it arrives.
     *
     * The consumer returns false to stop intentionally; this is a normal termination,
     * not an error. The hard operation cap and overall timeout still apply.
     *
     * @param  callable(array<string, mixed>): bool  $consumer
     * @param  int|null  $operationLimit  operations woob may emit; null uses the configured cap (0 = unlimited)
     * @return array{seen: int, stoppedEarly: bool}
     */
    public function streamHistory(string $accountId, string $module, ?array $credentials, string $instance, callable $consumer, ?int $operationLimit = null): array
    {
        $this->assertSafeId($accountId, 'account id');
        $this->assertSafeModule($module);
        $this->assertSafeId($instance, 'instance');
        $operationLimit ??= $this->maxOperations;
        $ref = $accountId.'@'.$instance;

        $workdir = null;
        $env = $this->baseEnv();
        // Python block-buffers piped stdout unless explicitly disabled.
        $env['PYTHONUNBUFFERED'] = '1';
        if ($credentials !== null) {
            $workdir = $this->makeWorkdir($instance, $module, $credentials);
            $env['WOOB_BACKENDS'] = $workdir.'/backends';
        }

        $command = implode(' ', array_map('escapeshellarg', array_merge($this->baseArgs(), [
            'history', $ref, '--count', (string) $operationLimit, '-f', 'json_line',
        ])));

        $buffer = '';
        $seen = 0;
        $consumerStopped = false;
        $consumerException = null;
        $consumeLine = function (string $line) use ($consumer, $credentials, &$seen, &$consumerStopped, &$consumerException): bool {
            if (trim($line) === '') {
                return true;
            }

            $decoded = json_decode($line, true);
            if (! is_array($decoded)) {
                throw new WoobException($this->redact('Could not parse woob JSON line output.', $credentials));
            }

            $seen++;

            try {
                $continue = $consumer($decoded) !== false;
            } catch (\Throwable $e) {
                $consumerException = $e;
                throw $e;
            }

            if (! $continue) {
                $consumerStopped = true;
            }

            return $continue;
        };

        try {
            $runner = $this->streamRunner ?? $this->procStreamRunner();
            $result = $runner($command, $env, $this->timeout, $this->maxOutput, function (string $chunk) use (&$buffer, $consumeLine): bool {
                $buffer .= $chunk;

                while (($newline = strpos($buffer, "\n")) !== false) {
                    $line = substr($buffer, 0, $newline);
                    $buffer = substr($buffer, $newline + 1);
                    if (! $consumeLine($line)) {
                        return false;
                    }
                }

                return true;
            });
        } catch (WoobException $e) {
            throw $e;
        } catch (\Throwable $e) {
            if ($consumerException === $e) {
                throw $e;
            }
            throw new WoobException($this->redact('Failed to run woob ('.$this->binary.'): '.$e->getMessage(), $credentials), 0, $e);
        } finally {
            if ($workdir !== null) {
                $this->removeWorkdir($workdir);
            }
        }

        $stoppedEarly = (bool) ($result['stoppedEarly'] ?? false);
        $stderr = trim((string) ($result['stderr'] ?? ''));
        $exitCode = (int) ($result['exitCode'] ?? 0);

        // A backend error wins even when our intentional stop killed the child;
        // otherwise the outcome would depend on whether woob exited first.
        if (preg_match('/^(?:Error|Bug)\([^)]*\):.*$/m', $stderr, $matches)) {
            throw new WoobException($this->redact(trim($matches[0]), $credentials));
        }

        // The exit code from our own early kill is expected; real process
        // errors still win when woob exited before the consumer stopped.
        if ($stoppedEarly) {
            return ['seen' => $seen, 'stoppedEarly' => true];
        }

        // Surface the real process error before attempting to decode a partial
        // trailing line left by a crash.
        if ($exitCode !== 0) {
            $message = $stderr !== '' ? $stderr : 'exit code '.$exitCode;
            if ($exitCode === 127) {
                $message = 'woob binary not found — install woob (pip install woob / apt install weboob) or set WOOB_BINARY.';
            }

            throw new WoobException($this->redact($message, $credentials));
        }

        if ($consumerStopped) {
            return ['seen' => $seen, 'stoppedEarly' => true];
        }

        if (trim($buffer) !== '') {
            // The last JSON line does not need a trailing newline.
            $consumeLine($buffer);
        }

        return ['seen' => $seen, 'stoppedEarly' => $consumerStopped];
    }

    /**
     * Run woob with the given args and decode stdout as a JSON array.
     *
     * @param  array<int, string>  $args
     * @return array<int, mixed>
     */
    private function runWoob(array $args, ?string $module = null, ?array $credentials = null, ?string $instance = null): array
    {
        $result = $this->runWoobRaw($args, $module, $credentials, $instance);

        $decoded = json_decode($result['stdout'], true);
        if (! is_array($decoded)) {
            // When a backend crashes (e.g. a module's XPath no longer matches the
            // bank site), woob exits 0 with empty stdout and prints "Error(...)" /
            // "Bug(...)" lines on stderr — surface those instead of the generic
            // parse message.
            if (preg_match('/^(?:Error|Bug)\([^)]*\):.*$/m', $result['stderr'], $matches)) {
                throw new WoobException($this->redact(trim($matches[0]), $credentials));
            }

            throw new WoobException($this->redact('Could not parse woob JSON output. '.$result['stderr'], $credentials));
        }

        return $decoded;
    }

    /**
     * Run woob with the given args, optionally inside an isolated temp workdir
     * (only when credentials are given, together with the module/instance for the INI).
     *
     * @param  array<int, string>  $args
     * @return array{stdout: string, stderr: string, exitCode: int}
     */
    private function runWoobRaw(array $args, ?string $module = null, ?array $credentials = null, ?string $instance = null): array
    {
        if ($module !== null) {
            $this->assertSafeModule($module);
        }
        if ($instance !== null) {
            $this->assertSafeId($instance, 'instance');
        }

        $workdir = null;
        $env = $this->baseEnv();
        if ($credentials !== null) {
            $workdir = $this->makeWorkdir($instance, $module, $credentials);
            // woob resolves the backends config as WOOB_BACKENDS, else
            // WOOB_WORKDIR/backends, else $XDG_CONFIG_HOME/woob/backends, else
            // $HOME/.config/woob/backends — the first one wins, so point it at
            // our isolated file.
            $env['WOOB_BACKENDS'] = $workdir.'/backends';
        }

        // String command + escapeshellarg: every argument is shell-quoted.
        $command = implode(' ', array_map('escapeshellarg', array_merge($this->baseArgs(), $args)));

        try {
            $result = ($this->runner ?? $this->procRunner())($command, $env, $this->timeout, $this->maxOutput);
        } catch (WoobException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new WoobException('Failed to run woob ('.$this->binary.'): '.$e->getMessage(), 0, $e);
        } finally {
            if ($workdir !== null) {
                $this->removeWorkdir($workdir);
            }
        }

        $result['stdout'] = (string) ($result['stdout'] ?? '');
        $result['stderr'] = (string) ($result['stderr'] ?? '');
        if ((int) $result['exitCode'] !== 0) {
            $message = trim($result['stderr']) !== '' ? $result['stderr'] : 'exit code '.$result['exitCode'];
            if ((int) $result['exitCode'] === 127) {
                $message = 'woob binary not found — install woob (pip install woob / apt install weboob) or set WOOB_BINARY.';
            }

            throw new WoobException($this->redact($message, $credentials));
        }

        return $result;
    }

    /**
     * Base command: the binary, plus the application subcommand for the
     * unified woob CLI (e.g. ["woob", "bank"]).
     *
     * @return array<int, string>
     */
    private function baseArgs(): array
    {
        return $this->app !== null
            ? [$this->binary, $this->app]
            : [$this->binary];
    }

    /**
     * Minimal environment for the child process (proc_open replaces the whole env).
     *
     * @return array<string, string>
     */
    private function baseEnv(): array
    {
        $env = [
            'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin',
            'HOME' => getenv('HOME') ?: '/',
            'LANG' => getenv('LANG') ?: 'C.UTF-8',
        ];
        if ($datadir = getenv('WOOB_DATADIR')) {
            $env['WOOB_DATADIR'] = $datadir;
        }

        return $env;
    }

    /**
     * Create a unique temp woob workdir (0700) holding the backends INI as a
     * single "backends" file (0600) — woob refuses group/other-readable configs.
     */
    private function makeWorkdir(string $instance, string $module, array $credentials): string
    {
        $base = sys_get_temp_dir().'/eagle-woob-'.bin2hex(random_bytes(8));
        if (! @mkdir($base, 0700, true) && ! is_dir($base)) {
            throw new WoobException('Could not create the temporary woob workdir.');
        }
        chmod($base, 0700);

        $ini = '['.$instance."]\n".'_module = '.$module."\n";
        foreach ($credentials as $key => $value) {
            if (! is_string($key) || ! preg_match('/^[A-Za-z0-9_]+$/', $key)) {
                throw new InvalidArgumentException('Invalid woob credential option name: '.$key);
            }
            // INI injection guard: strip line breaks from values.
            $ini .= $key.' = '.str_replace(["\r", "\n"], ' ', (string) $value)."\n";
        }

        $file = $base.'/backends';
        if (file_put_contents($file, $ini, LOCK_EX) === false) {
            throw new WoobException('Could not write the temporary woob backend config.');
        }
        chmod($file, 0600);

        return $base;
    }

    private function removeWorkdir(string $workdir): void
    {
        @unlink($workdir.'/backends');
        @rmdir($workdir);
    }

    /**
     * Remove credential values from any message before it reaches logs/UI.
     *
     * @param  array<string, mixed>|null  $credentials
     */
    private function redact(string $text, ?array $credentials): string
    {
        if ($credentials !== null) {
            foreach ($credentials as $value) {
                if (is_string($value) && $value !== '') {
                    $text = str_replace($value, '***', $text);
                }
            }
        }

        return mb_substr($text, 0, 500);
    }

    private function assertSafeModule(string $module): void
    {
        if (! preg_match('/^[A-Za-z0-9_]+$/', $module)) {
            throw new InvalidArgumentException('Invalid woob backend name: '.$module);
        }
    }

    private function assertSafeId(string $id, string $what): void
    {
        // Refuse option-like values (leading "-") and anything outside a strict charset.
        if ($id === '' || str_starts_with($id, '-') || ! preg_match('/^[A-Za-z0-9_.@-]+$/', $id)) {
            throw new InvalidArgumentException('Invalid woob '.$what.': '.$id);
        }
    }

    /**
     * Stream stdout chunks while enforcing an overall timeout and output caps.
     *
     * @return \Closure(string, array, int, int, callable): array{stderr: string, exitCode: int, stoppedEarly: bool}
     */
    private function procStreamRunner(): \Closure
    {
        return function (string $command, array $env, int $timeout, int $maxOutput, callable $onChunk): array {
            // exec replaces the shell with woob, so termination cannot orphan it.
            $process = proc_open('exec '.$command, [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ], $pipes, null, $env);

            if (! is_resource($process)) {
                throw new WoobException('Could not start the woob process.');
            }

            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);

            $stderr = '';
            $stdoutBytes = 0;
            $stderrBytes = 0;
            $start = microtime(true);
            $stoppedEarly = false;
            $stopRequested = false;
            $exitCode = null;
            $guardOutput = function (int $bytes) use ($maxOutput): void {
                if ($bytes > $maxOutput) {
                    throw new WoobException('woob output exceeded the maximum allowed size.');
                }
            };

            try {
                while (true) {
                    $read = [];
                    if (! feof($pipes[1])) {
                        $read[] = $pipes[1];
                    }
                    if (! feof($pipes[2])) {
                        $read[] = $pipes[2];
                    }

                    if ($read !== []) {
                        $write = null;
                        $except = null;
                        if (stream_select($read, $write, $except, 0, 200000) === false) {
                            throw new WoobException('Failed to read woob output.');
                        }

                        foreach ($read as $pipe) {
                            $chunk = fread($pipe, 8192);
                            if (! is_string($chunk) || $chunk === '') {
                                continue;
                            }

                            if ($pipe === $pipes[1]) {
                                $stdoutBytes += strlen($chunk);
                                $guardOutput($stdoutBytes);
                                if ($onChunk($chunk) === false) {
                                    $stopRequested = true;
                                    break;
                                }
                            } else {
                                $stderrBytes += strlen($chunk);
                                $guardOutput($stderrBytes);
                                $stderr .= $chunk;
                            }
                        }
                    }

                    if ($stopRequested) {
                        break;
                    }

                    $status = proc_get_status($process);
                    if (! $status['running']) {
                        // The process ended: drain both pipes before returning its status.
                        $chunk = stream_get_contents($pipes[1]);
                        if (is_string($chunk) && $chunk !== '') {
                            $stdoutBytes += strlen($chunk);
                            $guardOutput($stdoutBytes);
                            $onChunk($chunk);
                        }

                        $chunk = stream_get_contents($pipes[2]);
                        if (is_string($chunk) && $chunk !== '') {
                            $stderrBytes += strlen($chunk);
                            $guardOutput($stderrBytes);
                            $stderr .= $chunk;
                        }

                        $exitCode = $status['exitcode'];
                        break;
                    }

                    if (microtime(true) - $start > $timeout) {
                        throw new WoobException("woob command timed out after {$timeout}s.");
                    }

                    usleep(10000);
                }
            } finally {
                $status = proc_get_status($process);
                if ($status['running']) {
                    proc_terminate($process, 9);
                    $stoppedEarly = $stopRequested;

                    // Do not strand an Error/Bug line that shared a select batch
                    // with the stop-triggering stdout chunk. Wait briefly for the
                    // kill, then drain both pipes; stdout is not consumed again.
                    $deadline = microtime(true) + 1.0;
                    do {
                        $status = proc_get_status($process);
                        if (! $status['running']) {
                            break;
                        }
                        usleep(10000);
                    } while (microtime(true) < $deadline);

                    $chunk = stream_get_contents($pipes[1]);
                    if (is_string($chunk) && $chunk !== '') {
                        $stdoutBytes += strlen($chunk);
                        $guardOutput($stdoutBytes);
                    }
                    $chunk = stream_get_contents($pipes[2]);
                    if (is_string($chunk) && $chunk !== '') {
                        $stderrBytes += strlen($chunk);
                        $guardOutput($stderrBytes);
                        $stderr .= $chunk;
                    }
                } elseif ($exitCode === null) {
                    // The consumer stopped after woob had already exited: keep
                    // its real status and stderr instead of hiding a crash.
                    $exitCode = $status['exitcode'];
                    $chunk = stream_get_contents($pipes[2]);
                    if (is_string($chunk) && $chunk !== '') {
                        $stderrBytes += strlen($chunk);
                        $guardOutput($stderrBytes);
                        $stderr .= $chunk;
                    }
                }
                fclose($pipes[1]);
                fclose($pipes[2]);
                $closeCode = proc_close($process);
                if ($exitCode === null || $exitCode < 0) {
                    $exitCode = $closeCode;
                }
            }

            return ['stderr' => $stderr, 'exitCode' => (int) $exitCode, 'stoppedEarly' => $stoppedEarly];
        };
    }

    /**
     * Default process runner: proc_open with a hard timeout and output cap.
     *
     * @return \Closure(array, array, int, int): array{stdout: string, stderr: string, exitCode: int}
     */
    private function procRunner(): \Closure
    {
        return function (string $command, array $env, int $timeout, int $maxOutput): array {
            $process = proc_open('exec '.$command, [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ], $pipes, null, $env);

            if (! is_resource($process)) {
                throw new WoobException('Could not start the woob process.');
            }

            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);

            $stdout = '';
            $stderr = '';
            $start = microtime(true);

            while (true) {
                $read = [];
                if (! feof($pipes[1])) {
                    $read[] = $pipes[1];
                }
                if (! feof($pipes[2])) {
                    $read[] = $pipes[2];
                }

                if ($read !== []) {
                    $write = null;
                    $except = null;
                    stream_select($read, $write, $except, 0, 200000);
                    foreach ($read as $pipe) {
                        $chunk = fread($pipe, 8192);
                        if (is_string($chunk) && $chunk !== '') {
                            if ($pipe === $pipes[1]) {
                                $stdout .= $chunk;
                            } else {
                                $stderr .= $chunk;
                            }
                        }
                    }
                }

                if (strlen($stdout) > $maxOutput || strlen($stderr) > $maxOutput) {
                    proc_terminate($process, 9);
                    proc_close($process);

                    throw new WoobException('woob output exceeded the maximum allowed size.');
                }

                $status = proc_get_status($process);
                if (! $status['running']) {
                    $stdout .= (string) stream_get_contents($pipes[1]);
                    $stderr .= (string) stream_get_contents($pipes[2]);
                    fclose($pipes[1]);
                    fclose($pipes[2]);
                    $exitCode = $status['exitcode'] >= 0 ? $status['exitcode'] : proc_close($process);
                    if ($status['exitcode'] < 0) {
                        proc_close($process);
                    }

                    return ['stdout' => $stdout, 'stderr' => $stderr, 'exitCode' => $exitCode];
                }

                if (microtime(true) - $start > $timeout) {
                    proc_terminate($process, 9);
                    proc_close($process);

                    throw new WoobException("woob command timed out after {$timeout}s.");
                }

                usleep(10000);
            }
        };
    }
}
