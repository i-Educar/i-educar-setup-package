<?php

declare(strict_types=1);

/**
 * Implementação do enum legado — carregada por {@see register_portabilis_tipo_boletim.php}.
 *
 * @see Portabilis_Model_Report_TipoBoletim no core (src/Legacy/Portabilis/Model/Report/TipoBoletim.php)
 */
class Portabilis_Model_Report_TipoBoletim extends CoreExt_Enum
{
    public const NUMERIC = 1;

    public const CONCEPTUAL = 2;

    public const CONCEPTUAL_LANDSCAPE = 3;

    public const PARECER_DESCRITIVO_COMPONENTE = 9;

    public const PARECER_DESCRITIVO_GERAL = 10;

    protected $_data = [
        self::NUMERIC => 'Boletim numérico',
        self::CONCEPTUAL => 'Boletim conceitual',
        self::PARECER_DESCRITIVO_COMPONENTE => 'Parecer descritivo por componente',
        self::PARECER_DESCRITIVO_GERAL => 'Parecer descritivo geral',
    ];

    /** @var array<int, string> */
    protected $_reports = [
        self::NUMERIC => 'report-card',
        self::CONCEPTUAL => 'conceptual-report-card',
        self::CONCEPTUAL_LANDSCAPE => 'conceptual-landscape-report-card',
        self::PARECER_DESCRITIVO_COMPONENTE => 'descriptive-opinion-report-card',
        self::PARECER_DESCRITIVO_GERAL => 'general-opinion-report-card',
    ];

    public function getReports()
    {
        return $this->_reports;
    }

    public static function getInstance()
    {
        return self::_getInstance(__CLASS__);
    }
}
