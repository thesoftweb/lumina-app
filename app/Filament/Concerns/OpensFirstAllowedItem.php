<?php

namespace App\Filament\Concerns;

/**
 * Cluster só abre para quem pode ver ao menos uma das telas dele.
 * Sem isto, um perfil sem acesso a nenhuma tela cairia numa página vazia ao digitar o endereço.
 */
trait OpensFirstAllowedItem
{
    public static function canAccess(): bool
    {
        return static::canAccessClusteredComponents();
    }
}
