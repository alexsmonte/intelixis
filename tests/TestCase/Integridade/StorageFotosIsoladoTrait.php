<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use Cake\Core\Configure;

/** Storage vazio e exclusivo para testes HTTP sem operacoes de gravacao de fotos. */
trait StorageFotosIsoladoTrait
{
    private ?string $storageFotosIsolado = null;
    private mixed $storageFotosAnterior = null;

    private function iniciarStorageFotosIsolado(): void
    {
        // Chamado somente depois das verificacoes do banco e da transacao da suite.
        $tmp = realpath(sys_get_temp_dir());
        if (PHP_SAPI !== 'cli' || $tmp === false) {
            throw new \RuntimeException('Storage de teste nao autorizado.');
        }
        $this->storageFotosAnterior = Configure::read('Intelixis.testPhotoStorageRoot');
        $dir = $tmp . DIRECTORY_SEPARATOR . 'intelixis-fotos-teste-' . bin2hex(random_bytes(12));
        if (!mkdir($dir, 0700)) {
            throw new \RuntimeException('Nao foi possivel criar o storage isolado.');
        }
        $this->storageFotosIsolado = $dir;
        Configure::write('Intelixis.testPhotoStorageRoot', $dir);
    }

    private function finalizarStorageFotosIsolado(): void
    {
        $dir = $this->storageFotosIsolado;
        if ($dir === null) {
            return;
        }
        try {
            // Nestas suites nao se espera gravar nenhum arquivo. Nunca limpar recursivamente.
            $tmp = realpath(sys_get_temp_dir());
            if ($tmp === false || is_link($dir) || realpath($dir) !== $dir
                || dirname($dir) !== $tmp
                || !preg_match('/^intelixis-fotos-teste-[0-9a-f]{24}$/D', basename($dir))) {
                throw new \RuntimeException('Recusada limpeza de caminho nao isolado.');
            }
            if (scandir($dir) !== ['.', '..']) {
                throw new \RuntimeException('Storage de teste deveria estar vazio; preservado para inspecao.');
            }
            if (!rmdir($dir)) {
                throw new \RuntimeException('Nao foi possivel remover o storage vazio de teste.');
            }
        } finally {
            if ($this->storageFotosAnterior === null) {
                Configure::delete('Intelixis.testPhotoStorageRoot');
            } else {
                Configure::write('Intelixis.testPhotoStorageRoot', $this->storageFotosAnterior);
            }
            $this->storageFotosIsolado = null;
        }
    }
}
