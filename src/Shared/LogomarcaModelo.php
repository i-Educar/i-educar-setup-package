<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

/**
 * PNG avulso da cidade modelo. Não reaproveita o brasão da república.
 */
final class LogomarcaModelo
{
    public const ARQUIVO = 'logo-modelopolis.png';

    public static function png(): string
    {
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagepng')) {
            throw new \RuntimeException('A extensão GD do PHP é necessária para gerar a logomarca.');
        }

        $imagem = imagecreatetruecolor(480, 480);
        imagealphablending($imagem, true);
        $azul = imagecolorallocate($imagem, 11, 58, 106);
        $branco = imagecolorallocate($imagem, 255, 255, 255);
        $dourado = imagecolorallocate($imagem, 201, 162, 39);
        imagefilledrectangle($imagem, 0, 0, 479, 479, $azul);
        imagefilledellipse($imagem, 240, 210, 280, 280, $branco);
        imageellipse($imagem, 240, 210, 300, 300, $dourado);
        imageellipse($imagem, 240, 210, 302, 302, $dourado);

        $fonte = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';

        if (function_exists('imagettftext') && is_file($fonte)) {
            imagettftext($imagem, 92, 0, 168, 250, $azul, $fonte, 'M');
            imagettftext($imagem, 28, 0, 132, 420, $branco, $fonte, 'MODELO');
        } else {
            imagestring($imagem, 5, 228, 190, 'M', $azul);
            imagestring($imagem, 5, 200, 400, 'MODELO', $branco);
        }

        ob_start();
        imagepng($imagem);
        $binario = ob_get_clean();
        imagedestroy($imagem);

        if (!is_string($binario) || $binario === '') {
            throw new \RuntimeException('Não foi possível gerar o PNG da logomarca.');
        }

        return $binario;
    }

    /**
     * @return list<string>
     */
    public static function gravar(string $binario): array
    {
        $destinos = [
            public_path('intranet/imagens/' . self::ARQUIVO),
            base_path('ieducar/modules/Reports/ReportLogos/' . self::ARQUIVO),
        ];
        $gravados = [];

        foreach ($destinos as $caminho) {
            $pasta = dirname($caminho);

            // Symlink quebrado (ex.: Reports → /var/www/...) — não tenta mkdir.
            if (is_link($pasta) && !is_dir($pasta)) {
                continue;
            }

            if (!is_dir($pasta)) {
                try {
                    if (!mkdir($pasta, 0775, true) && !is_dir($pasta)) {
                        continue;
                    }
                } catch (\Throwable) {
                    continue;
                }
            }

            if (@file_put_contents($caminho, $binario) === false) {
                continue;
            }
            $gravados[] = $caminho;
        }

        return $gravados;
    }
}
