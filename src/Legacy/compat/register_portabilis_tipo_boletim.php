<?php

declare(strict_types=1);

/**
 * Regista autoload da classe legada apenas quando CoreExt_Enum (ieducar/lib) já puder ser carregada.
 */
if (class_exists('Portabilis_Model_Report_TipoBoletim', false)) {
    return;
}

spl_autoload_register(static function (string $class): void {
    if ($class !== 'Portabilis_Model_Report_TipoBoletim') {
        return;
    }

    if (class_exists('Portabilis_Model_Report_TipoBoletim', false)) {
        return;
    }

    if (!class_exists('CoreExt_Enum', false)) {
        class_exists('CoreExt_Enum', true);
    }

    if (!class_exists('CoreExt_Enum', false)) {
        return;
    }

    require __DIR__ . '/Portabilis_Model_Report_TipoBoletim.impl.php';
}, true, true);
