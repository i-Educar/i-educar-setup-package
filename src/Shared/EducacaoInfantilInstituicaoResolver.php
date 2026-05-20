<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyInstitution;
use Illuminate\Support\Collection;

final class EducacaoInfantilInstituicaoResolver
{
    /**
     * @return list<int>
     */
    public static function ids(): array
    {
        $envId = env('IEDUCAR_SETUP_INSTITUICAO_ID');
        if ($envId !== null && $envId !== '') {
            return [(int) $envId];
        }

        /** @var Collection<int, int> $ids */
        $ids = LegacyInstitution::query()
            ->pluck('cod_instituicao')
            ->map(fn ($v) => (int) $v);

        return $ids->values()->all();
    }
}
