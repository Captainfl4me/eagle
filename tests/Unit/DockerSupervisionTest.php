<?php

namespace Tests\Unit;

use Tests\TestCase;

class DockerSupervisionTest extends TestCase
{
    public function test_worker_is_supervised_and_restarted(): void
    {
        $worker = $this->programSection('eagle-worker');

        $this->assertStringContainsString('command=php artisan queue:work --no-interaction --verbose', $worker);
        $this->assertStringContainsString('autostart=%(ENV_EAGLE_WORKER_AUTOSTART)s', $worker);
        $this->assertStringContainsString('autorestart=true', $worker);
        $this->assertStringContainsString('startsecs=1', $worker);
        $this->assertStringContainsString('startretries=5', $worker);
        $this->assertStringContainsString('stopasgroup=true', $worker);
        $this->assertStringContainsString('killasgroup=true', $worker);
    }

    public function test_entrypoint_only_autostarts_the_worker_for_the_database_queue(): void
    {
        $entrypoint = $this->readFile('docker/entrypoint.sh');

        $this->assertStringContainsString('if [ "${QUEUE_CONNECTION:-database}" = "database" ]', $entrypoint);
        $this->assertStringContainsString('export EAGLE_WORKER_AUTOSTART=true', $entrypoint);
        $this->assertStringContainsString('export EAGLE_WORKER_AUTOSTART=false', $entrypoint);
        $this->assertStringContainsString('exec /usr/bin/supervisord -n -c /etc/eagle-supervisord.conf', $entrypoint);
    }

    public function test_http_server_is_supervised_directly_with_the_configured_port(): void
    {
        $server = $this->programSection('eagle-server');

        $this->assertStringContainsString('command=php -S 0.0.0.0:%(ENV_APP_PORT)s /var/www/html/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php', $server);
        $this->assertStringContainsString('directory=/var/www/html/public', $server);
        $this->assertStringContainsString('environment=PHP_CLI_SERVER_WORKERS="1"', $server);
        $this->assertStringNotContainsString('artisan serve', $server);
        $this->assertStringContainsString('autorestart=true', $server);
        $this->assertStringContainsString('startsecs=1', $server);
        $this->assertStringContainsString('startretries=5', $server);
        $this->assertStringContainsString('stopasgroup=true', $server);
        $this->assertStringContainsString('killasgroup=true', $server);
        $this->assertStringContainsString('export APP_PORT="${APP_PORT:-8080}"', $this->readFile('docker/entrypoint.sh'));
    }

    public function test_supervisor_logs_to_stdout_without_duplicate_file_logging(): void
    {
        $config = $this->readFile('docker/supervisord.conf');

        $this->assertStringContainsString("nodaemon=true\nlogfile=/dev/null", $config);
    }

    public function test_docker_image_installs_and_copies_the_supervisor_configuration(): void
    {
        $dockerfile = $this->readFile('Dockerfile');

        $this->assertStringContainsString("        supervisor \\\n", $dockerfile);
        $this->assertStringContainsString('COPY docker/supervisord.conf /etc/eagle-supervisord.conf', $dockerfile);
    }

    private function programSection(string $name): string
    {
        $config = $this->readFile('docker/supervisord.conf');
        $pattern = '/^\[program:'.preg_quote($name, '/').'\]\R(.*?)(?=^\[|\z)/ms';

        $this->assertSame(1, preg_match($pattern, $config, $matches));

        return $matches[1];
    }

    private function readFile(string $path): string
    {
        $contents = file_get_contents(base_path($path));
        $this->assertIsString($contents);

        return $contents;
    }
}
