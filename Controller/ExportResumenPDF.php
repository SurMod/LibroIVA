<?php
/**
 * Plugin LibroIVA para FacturaScripts
 * Exporta el Libro de IVA trimestral en PDF:
 *   Pagina 1 - Facturas emitidas (detalle)
 *   Pagina 2 - Facturas recibidas / compras (detalle)
 *   Pagina 3 - Resumen global (Mod.303 + Mod.130) para el gestor
 *
 * Las páginas 1 y 2 son el detalle de facturas (tal cual constan en
 * facturascli/facturasprov). La página 3 (la que de verdad importa para
 * Hacienda) usa el IVA repercutido, el IVA soportado y los gastos
 * deducibles según CONTABILIDAD (cuentas 477, 472 y grupo 6 excepto 678),
 * porque el importe real puede haberse ajustado en el asiento (p.ej.
 * prorrata de IVA) y no coincidir con el de la factura de origen.
 */

namespace FacturaScripts\Plugins\LibroIVA\Controller;

use FacturaScripts\Core\Base\Controller;
use FacturaScripts\Core\DataSrc\Empresas;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Lib\Export\PDFExport;
use FacturaScripts\Dinamic\Model\FormatoDocumento;
use FacturaScripts\Plugins\LibroIVA\Lib\LibroIVA\Trimestre;

class ExportResumenPDF extends Controller
{
    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['menu'] = 'accounting';
        $data['title'] = 'Exportar Libro IVA PDF';
        $data['icon'] = 'fas fa-file-pdf';
        $data['showonmenu'] = false;
        return $data;
    }

    public function privateCore(&$response, $user, $permissions): void
    {
        parent::privateCore($response, $user, $permissions);

        $idempresa = Trimestre::empresaValida((int)$this->request->get('idempresa', 0), $user->idempresa);
        $libro = new Trimestre(
            $idempresa,
            (int)$this->request->get('anyo', date('Y')),
            (int)$this->request->get('trimestre', (int)ceil(date('n') / 3))
        );
        $datos = $libro->datos;
        $periodo = "T{$libro->trimestre} {$libro->anyo} ({$libro->fechaInicio} / {$libro->fechaFin})";
        if (Empresas::count() > 1) {
            $periodo .= ' - ' . Empresas::get($idempresa)->nombrecorto;
        }

        $idformato = $this->getIdFormato($idempresa);

        // Iniciar PDF
        $pdf = new PDFExport();
        $pdf->newDoc("Libro IVA - {$periodo}", $idformato, 'es_ES');
        $pdf->setCompany($idempresa);

        // ============================================================
        // PAGINA 1 - Facturas emitidas
        // ============================================================
        $hF    = ['N Factura', 'Fecha', 'Cliente', 'NIF', 'Base', 'IVA 21%', 'IRPF -15%', 'Total'];
        $rowsF = [];
        foreach ($libro->facturas as $f) {
            $rowsF[] = [
                $f['codigo']        ?? '',
                $f['fecha']         ?? '',
                $f['nombrecliente'] ?? '',
                $f['cifnif']        ?? '',
                number_format((float)($f['neto']      ?? 0), 2, ',', '.') . ' EUR',
                number_format((float)($f['totaliva']  ?? 0), 2, ',', '.') . ' EUR',
                '-' . number_format((float)($f['totalirpf'] ?? 0), 2, ',', '.') . ' EUR',
                number_format((float)($f['total']     ?? 0), 2, ',', '.') . ' EUR',
            ];
        }
        $rowsF[] = [
            'TOTAL', '', $datos['num_facturas'] . ' facturas', '',
            number_format($datos['neto_ventas'], 2, ',', '.') . ' EUR',
            number_format($datos['iva_repercutido_facturas'], 2, ',', '.') . ' EUR',
            '-' . number_format($datos['irpf_retenido'], 2, ',', '.') . ' EUR',
            number_format($datos['total_ventas'], 2, ',', '.') . ' EUR',
        ];
        $pdf->addTablePage($hF, $rowsF, [], "Facturas Emitidas - {$periodo}");

        // ============================================================
        // PAGINA 2 - Facturas recibidas (compras y gastos)
        // ============================================================
        $hC    = ['N', 'Fecha', 'Proveedor', 'NIF', 'Base', 'IVA', 'Total'];
        $rowsC = [];
        foreach ($libro->compras as $c) {
            $rowsC[] = [
                $c['codigo']     ?? '',
                $c['fecha']      ?? '',
                $c['nombreprov'] ?? '',
                $c['cifnif']     ?? '',
                number_format((float)($c['neto']     ?? 0), 2, ',', '.') . ' EUR',
                number_format((float)($c['totaliva'] ?? 0), 2, ',', '.') . ' EUR',
                number_format((float)($c['total']    ?? 0), 2, ',', '.') . ' EUR',
            ];
        }
        $rowsC[] = [
            'TOTAL', '', $datos['num_compras'] . ' compras', '',
            number_format($datos['neto_compras_facturas'], 2, ',', '.') . ' EUR',
            number_format($datos['iva_soportado_facturas'], 2, ',', '.') . ' EUR',
            number_format($datos['total_compras'], 2, ',', '.') . ' EUR',
        ];
        $pdf->addTablePage($hC, $rowsC, [], "Facturas Recibidas - {$periodo}");

        // ============================================================
        // PAGINA 3 - Resumen global para el gestor
        // ============================================================
        $origenDatos = $datos['contabilidad_disponible']
            ? 'según contabilidad'
            : 'según facturas — no se ha encontrado contabilidad para este periodo';

        $hR    = ['Concepto', 'Importe'];
        $rowsR = [
            ["IVA - MODELO 303 ({$origenDatos})", ''],
            ['  IVA repercutido (casilla 01) — cuenta 477',
                number_format($datos['iva_repercutido'], 2, ',', '.') . ' EUR'],
            ['  IVA soportado deducible (casilla 28) — cuenta 472',
                number_format($datos['iva_soportado'], 2, ',', '.') . ' EUR'],
            ['', ''],
            ['IVA A INGRESAR A HACIENDA (Mod. 303)',
                number_format($datos['iva_a_pagar'], 2, ',', '.') . ' EUR'],
            ['', ''],
            ['IRPF - MODELO 130 (estimacion directa simplificada)', ''],
            ['Ingresos netos (base facturas emitidas)',
                number_format($datos['neto_ventas'], 2, ',', '.') . ' EUR'],
            ['Gastos deducibles (cuentas 6xx, sin la 678)',
                number_format($datos['gastos_deducibles'], 2, ',', '.') . ' EUR'],
            ['Rendimiento neto estimado',
                number_format($datos['beneficio_neto'], 2, ',', '.') . ' EUR'],
            ['IRPF retenido por clientes (ya ingresado)',
                number_format($datos['irpf_retenido'], 2, ',', '.') . ' EUR'],
            ['', ''],
            ['Detalle facturación (referencia, no coincide necesariamente con contabilidad)', ''],
            ['  Facturas emitidas (' . $datos['num_facturas'] . ') — IVA repercutido en factura',
                number_format($datos['iva_repercutido_facturas'], 2, ',', '.') . ' EUR'],
            ['  Facturas recibidas (' . $datos['num_compras'] . ') — IVA soportado en factura',
                number_format($datos['iva_soportado_facturas'], 2, ',', '.') . ' EUR'],
        ];
        $pdf->addTablePage($hR, $rowsR, [], "Resumen para el gestor - {$periodo}");

        // Salida PDF
        $this->setTemplate(false);
        $pdf->show($response);
    }

    /**
     * Formato "Libro IVA" (de esta empresa si lo tiene); si no, el que se aplica
     * solo en esta empresa; y si no, el primero que haya.
     */
    private function getIdFormato(int $idempresa): int
    {
        $deEmpresa = Where::eq('idempresa', $idempresa);
        $libro = Where::eq('nombre', 'Libro IVA');
        foreach ([[$libro, $deEmpresa], [$libro], [Where::eq('autoaplicar', true), $deEmpresa], []] as $where) {
            foreach (FormatoDocumento::all($where, ['id' => 'ASC'], 0, 1) as $formato) {
                return (int)$formato->id;
            }
        }

        return 0;
    }
}
