<?php
/**
 * Plugin LibroIVA para FacturaScripts
 * Libro de IVA trimestral para autónomos comerciales en España.
 *
 * Los cálculos están en Lib/LibroIVA/Trimestre, compartidos con el PDF.
 */

namespace FacturaScripts\Plugins\LibroIVA\Controller;

use FacturaScripts\Core\DataSrc\Empresas;
use FacturaScripts\Core\Lib\ExtendedController\PanelController;
use FacturaScripts\Plugins\LibroIVA\Lib\LibroIVA\Trimestre;

class ResumenTrimestral extends PanelController
{
    /** @var array Totales y cálculos del trimestre */
    public $datos = [];

    /** @var array Facturas emitidas del trimestre */
    public $facturas = [];

    /** @var array Facturas de compras/gastos del trimestre */
    public $compras = [];

    /** @var int Año seleccionado */
    public $anyo;

    /** @var int Trimestre (1-4) */
    public $trimestre;

    /** @var int Empresa seleccionada */
    public $idempresa;

    /** @var array Empresas disponibles en el selector */
    public $empresas = [];

    /** @var array Años disponibles en el selector */
    public $anyosDisponibles = [];

    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['menu'] = 'accounting';
        $data['title'] = 'Libro de IVA';
        $data['icon'] = 'fas fa-book';
        return $data;
    }

    protected function createViews(): void
    {
        $this->addHtmlView(
            'ResumenTrimestral',
            'ResumenTrimestral',
            'FacturaCliente',
            'Libro de IVA',
            'fas fa-book'
        );
    }

    protected function loadData($viewName, $view): void
    {
        if ($viewName !== 'ResumenTrimestral') {
            return;
        }

        // Años disponibles
        $anyoActual = (int)date('Y');
        for ($y = $anyoActual; $y >= $anyoActual - 3; $y--) {
            $this->anyosDisponibles[] = $y;
        }

        $this->empresas = Empresas::all();
        $this->idempresa = Trimestre::empresaValida(
            (int)$this->request->get('idempresa', 0),
            $this->user->idempresa
        );

        $trimestre = new Trimestre(
            $this->idempresa,
            (int)$this->request->get('anyo', $anyoActual),
            (int)$this->request->get('trimestre', (int)ceil(date('n') / 3))
        );
        $this->anyo = $trimestre->anyo;
        $this->trimestre = $trimestre->trimestre;
        $this->datos = $trimestre->datos;
        $this->facturas = $trimestre->facturas;
        $this->compras = $trimestre->compras;
    }
}
