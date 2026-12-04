<?php

namespace App\Filament\Resources\Productos\Pages;

use App\Filament\Resources\Productos\ProductoResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProductos extends ListRecords
{
    protected static string $resource = ProductoResource::class;
    protected string $view = 'filament.resources.productos.pages.list-productos';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportarPdf')
                ->label('Descargar precios')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->url(route('admin.precios.pdf')),
            CreateAction::make(),
        ];
    }
}
