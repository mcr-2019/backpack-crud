<?php

namespace Backpack\CRUD;

use Illuminate\Support\Facades\Facade;

/**
 * Facade for the request-scoped CrudPanel instance.
 */
class CrudPanelFacade extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return CrudPanel::class;
    }
}
