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
     * @param  \Closure|null  $runner  fn(array $escapedCommand, array $env, int $timeout, int $maxOutput): array{stdout: string, stderr: string, exitCode: int}
     */
    public function __construct(
        private ?string $binary = null,
        private ?int $timeout = null,
        private ?int $maxOutput = null,
        private ?\Closure $runner = null,
    ) {
        $this->binary ??= (string) config('services.woob.binary', 'boobank');
        $this->timeout ??= (int) config('services.woob.timeout', 60);
        $this->maxOutput ??= (int) config('services.woob.max_output', 5 * 1024 * 1024);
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
                $raw = $this->runWoob(array_merge($args, ['-f', 'json']));
            } catch (WoobException $e) {
                $lastError = $e;

                continue;
            }

            $modules = [];
            foreach ($raw as $entry) {
                if (is_array($entry) && isset($entry['name']) && is_string($entry['name']) && $entry['name'] !== '') {
                    $modules[] = [
                        'name' => $entry['name'],
                        'description' => isset($entry['description']) && is_string($entry['description']) ? $entry['description'] : '',
                    ];
                }
            }
            usort($modules, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

            return $modules;
        }

        throw $lastError ?? new WoobException('Could not list woob modules.');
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

        $ops = $this->runWoob(['history', $ref, '-f', 'json'], $module, $credentials, $instance);

        return array_values(array_filter($ops, 'is_array'));
    }

    /**
     * Run boobank with the given args, optionally inside an isolated temp workdir
     * (only when credentials are given, together with the module/instance for the INI).
     *
     * @param  array<int, string>  $args
     * @return array<int, mixed>
     */
    private function runWoob(array $args, ?string $module = null, ?array $credentials = null, ?string $instance = null): array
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
            $env['WOOB_WORKDIR'] = $workdir;
        }

        // String command + escapeshellarg: every argument is shell-quoted.
        $command = implode(' ', array_map('escapeshellarg', array_merge([$this->binary], $args)));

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

        $stderr = (string) ($result['stderr'] ?? '');
        if ((int) $result['exitCode'] !== 0) {
            $message = trim($stderr) !== '' ? $stderr : 'exit code '.$result['exitCode'];
            if ((int) $result['exitCode'] === 127) {
                $message = 'woob binary not found — install woob (pip install woob / apt install weboob) or set WOOB_BINARY.';
            }

            throw new WoobException($this->redact($message, $credentials));
        }

        $decoded = json_decode((string) ($result['stdout'] ?? ''), true);
        if (! is_array($decoded)) {
            throw new WoobException($this->redact('Could not parse woob JSON output. '.$stderr, $credentials));
        }

        return $decoded;
    }

    /**
     * Minimal environment for the child process (proc_open replaces the whole env).
     *
     * @return array<string, string>
     */
    private function baseEnv(): array
    {
        return [
            'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin',
            'HOME' => getenv('HOME') ?: '/',
            'LANG' => getenv('LANG') ?: 'C.UTF-8',
        ];
    }

    /**
     * Create a unique temp woob workdir holding the backend INI file (0700/0600).
     */
    private function makeWorkdir(string $instance, string $module, array $credentials): string
    {
        $base = sys_get_temp_dir().'/eagle-woob-'.bin2hex(random_bytes(8));
        $backends = $base.'/backends';
        if (! @mkdir($backends, 0700, true) && ! is_dir($backends)) {
            throw new WoobException('Could not create the temporary woob workdir.');
        }

        $ini = '['.$instance."]\n".'_module = '.$module."\n";
        foreach ($credentials as $key => $value) {
            if (! is_string($key) || ! preg_match('/^[A-Za-z0-9_]+$/', $key)) {
                throw new InvalidArgumentException('Invalid woob credential option name: '.$key);
            }
            // INI injection guard: strip line breaks from values.
            $ini .= $key.' = '.str_replace(["\r", "\n"], ' ', (string) $value)."\n";
        }

        $file = $backends.'/'.$instance.'.conf';
        if (file_put_contents($file, $ini, LOCK_EX) === false) {
            throw new WoobException('Could not write the temporary woob backend config.');
        }
        chmod($file, 0600);

        return $base;
    }

    private function removeWorkdir(string $workdir): void
    {
        foreach (glob($workdir.'/backends/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($workdir.'/backends');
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
     * Default process runner: proc_open with a hard timeout and output cap.
     *
     * @return \Closure(array, array, int, int): array{stdout: string, stderr: string, exitCode: int}
     */
    private function procRunner(): \Closure
    {
        return function (string $command, array $env, int $timeout, int $maxOutput): array {
            $process = proc_open($command, [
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
