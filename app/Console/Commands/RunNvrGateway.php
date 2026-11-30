<?php

namespace App\Console\Commands;

use App\Support\NvrRegistry;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

#[Signature('sentra:nvr-gateway {--binary= : Lokasi executable MediaMTX} {--check : Uji konfigurasi tanpa mengambil kamera}')]
#[Description('Jalankan gateway HLS lokal dan muat ulang pengaturan NVR')]
class RunNvrGateway extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(NvrRegistry $registry): int
    {
        $binary = $this->option('binary') ?: base_path('tools/mediamtx/mediamtx.exe');
        if (! is_file($binary)) {
            $this->error('MediaMTX belum tersedia. Gunakan --binary dengan executable MediaMTX 1.21.3.');

            return self::FAILURE;
        }
        $folder = storage_path('app/private/nvr-gateway');
        if (! is_dir($folder) && ! mkdir($folder, 0700, true) && ! is_dir($folder)) {
            $this->error('Folder privat gateway tidak dapat dibuat.');

            return self::FAILURE;
        }
        if (PHP_OS_FAMILY === 'Windows') {
            $identity = new Process(['whoami', '/user', '/fo', 'csv', '/nh']);
            $identity->mustRun();
            $sid = str_getcsv(trim($identity->getOutput()), ',', '"', '')[1] ?? '';
            if (! preg_match('/^S-1-[0-9-]+$/', $sid)) {
                $this->error('Identitas Windows tidak dapat diverifikasi.');

                return self::FAILURE;
            }
            (new Process(['icacls', $folder, '/inheritance:r', '/grant:r', '*'.$sid.':(OI)(CI)F', '*S-1-5-18:(OI)(CI)F']))->mustRun();
        } else {
            chmod($folder, 0700);
        }
        $lock = fopen($folder.'/gateway.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->error('Gateway Sentra sudah berjalan.');

            return self::FAILURE;
        }
        $file = $folder.'/mediamtx.yml';
        $process = null;
        $cleanup = function () use (&$process, $file): void {
            if ($process?->isRunning()) {
                $process->stop(2);
            }
            if (is_file($file)) {
                unlink($file);
            }
        };
        register_shutdown_function($cleanup);
        try {
            $configuration = $registry->gatewayConfiguration();
            if ($this->option('check')) {
                $data = json_decode($configuration, true);
                $data['paths'] = (object) [];
                $configuration = json_encode($data, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
            }
            file_put_contents($file, $configuration, LOCK_EX);
            chmod($file, 0600);
            $process = new Process([$binary, $file], $folder);
            $process->setTimeout(null);
            // Source URLs can appear in diagnostics, so do not display or persist child output.
            $process->disableOutput();
            $process->start();
            $this->info('Gateway lokal dimulai di 127.0.0.1:8898. Buka /nvr di Sentra. Ctrl+C untuk berhenti.');
            $ticks = 0;
            while ($process->isRunning()) {
                usleep(500000);
                $ticks++;
                if ($this->option('check') && $ticks >= 6) {
                    $this->info('Konfigurasi diterima MediaMTX. Tidak ada koneksi kamera yang diuji.');

                    return self::SUCCESS;
                }
                if (! $this->option('check') && $ticks % 10 === 0) {
                    $next = $registry->gatewayConfiguration();
                    if ($next !== $configuration) {
                        $process->stop(2);
                        file_put_contents($file, $next, LOCK_EX);
                        $configuration = $next;
                        $process->start();
                        $this->info('Pengaturan NVR dimuat ulang.');
                    }
                }
            }
            $this->error('Gateway berhenti. Periksa versi MediaMTX, izin folder dan penggunaan port 8898.');

            return self::FAILURE;
        } finally {
            $cleanup();
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
