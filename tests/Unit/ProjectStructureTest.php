<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Test ringan tanpa database: memastikan file penting untuk deployment ada
 * dan tidak ada praktik yang melemahkan pipeline atau keamanan.
 */
class ProjectStructureTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 2);
    }

    public function test_file_deployment_penting_tersedia(): void
    {
        foreach (['Dockerfile', 'nginx/default.conf', '.env.example', '.github/workflows/deploy.yml'] as $file) {
            $this->assertFileExists($this->root . '/' . $file, "$file harus ada di repository");
        }

        $this->assertNotEmpty(
            glob($this->root . '/docker-compose.y*ml'),
            'File docker-compose harus ada di repository'
        );
    }

    public function test_composer_json_dan_lock_valid(): void
    {
        foreach (['composer.json', 'composer.lock'] as $file) {
            $data = json_decode((string) file_get_contents($this->root . '/' . $file), true);
            $this->assertIsArray($data, "$file harus berupa JSON yang valid");
        }
    }

    public function test_env_tidak_ikut_di_repository_dan_validasi_lock_tidak_dilewati(): void
    {
        $gitignore = (string) file_get_contents($this->root . '/.gitignore');
        $this->assertMatchesRegularExpression('/^\.env\s*$/m', $gitignore, '.env harus ada di .gitignore');

        $workflow = (string) file_get_contents($this->root . '/.github/workflows/deploy.yml');
        $this->assertStringNotContainsString('--no-check-lock', $workflow, 'Validasi composer.lock tidak boleh dilewati');
    }
}