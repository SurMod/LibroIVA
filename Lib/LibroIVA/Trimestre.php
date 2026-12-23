<?php
/**
 * Plugin LibroIVA para FacturaScripts
 *
 * Reúne los datos de un trimestre para UNA empresa. Lo usan la pantalla y el
 * PDF, para que los dos enseñen siempre los mismos importes.
 *
 * El detalle sale de las facturas (facturascli/facturasprov). El IVA y los
 * gastos deducibles salen de la contabilidad (cuentas 477, 472 y grupo 6
 * excepto 678), porque el importe real puede haberse ajustado en el asiento.
 */

namespace FacturaScripts\Plugins\LibroIVA\Lib\LibroIVA;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\DataSrc\Empresas;

class Trimestre
{
    /** @var int */
    public $anyo;

    /** @var array Facturas recibidas */
    public $compras = [];

    /** @var array Totales y cálculos */
    public $datos = [];

    /** @var array Facturas emitidas */
    public $facturas = [];

    /** @var string */
    public $fechaFin;

    /** @var string */
    public $fechaInicio;

    /** @var int */
    public $idempresa;

    /** @var int 1-4 */
    public $trimestre;

    public function __construct(int $idempresa, int $anyo, int $trimestre)
    {
        $this->idempresa = $idempresa;
        $this->anyo = $anyo;
        $this->trimestre = $trimestre >= 1 && $trimestre <= 4 ? $trimestre : 1;

        $mesFin = $this->trimestre * 3;
        $this->fechaInicio = sprintf('%04d-%02d-01', $anyo, $mesFin - 2);
        $this->fechaFin = date('Y-m-t', mktime(0, 0, 0, $mesFin, 1, $anyo));

        $this->load(new DataBase());
    }

    /**
     * Devuelve la empresa pedida si existe; si no, la del usuario; y si no, la predeterminada.
     */
    public static function empresaValida(int $pedida, ?int $delUsuario): int
    {
        $ids = array_map(fn($empresa) => (int)$empresa->idempresa, Empresas::all());
        foreach ([$pedida, (int)$delUsuario] as $id) {
            if (in_array($id, $ids, true)) {
                return $id;
            }
        }

        return (int)Empresas::default()->idempresa;
    }

    private function load(DataBase $db): void
    {
        $where = ' WHERE idempresa = ' . $db->var2str($this->idempresa)
            . ' AND fecha >= ' . $db->var2str($this->fechaInicio)
            . ' AND fecha <= ' . $db->var2str($this->fechaFin);
        $orden = ' ORDER BY fecha ASC, codigo ASC';

        $this->facturas = $db->select('SELECT codigo, fecha, nombrecliente, cifnif, neto, totaliva, totalirpf, total'
            . ' FROM facturascli' . $where . $orden);
        $this->compras = $db->select('SELECT codigo, fecha, nombre AS nombreprov, cifnif, neto, totaliva, total'
            . ' FROM facturasprov' . $where . $orden);

        $ventas = $this->sumar($this->facturas, ['neto', 'totaliva', 'totalirpf', 'total']);
        $compras = $this->sumar($this->compras, ['neto', 'totaliva', 'total']);

        // FacturaScripts contabiliza cada factura al guardarla. Si aun así no hay
        // asientos (ejercicio sin plan contable, cerrado...), usamos las facturas
        // en vez de mostrar ceros falsos.
        $cuentas = new CuentaTotales($db, $this->idempresa, $this->fechaInicio, $this->fechaFin);
        $hayContabilidad = $cuentas->hayAsientos();
        if ($hayContabilidad) {
            $ivaRepercutido = $cuentas->saldoAcreedor('477');
            $ivaSoportado = $cuentas->saldoDeudor('472');
            // grupo 6 = gastos, excepto la 678 (gastos excepcionales, no deducibles)
            $gastos = $cuentas->saldoDeudor('6', ['678']);
        } else {
            $ivaRepercutido = $ventas['totaliva'];
            $ivaSoportado = $compras['totaliva'];
            $gastos = $compras['neto'];
        }

        $this->datos = [
            'fecha_inicio' => $this->fechaInicio,
            'fecha_fin' => $this->fechaFin,

            // ventas, según facturas
            'neto_ventas' => $ventas['neto'],
            'irpf_retenido' => $ventas['totalirpf'],
            'total_ventas' => $ventas['total'],
            'num_facturas' => count($this->facturas),
            'iva_repercutido_facturas' => $ventas['totaliva'],

            // compras, según facturas
            'neto_compras_facturas' => $compras['neto'],
            'iva_soportado_facturas' => $compras['totaliva'],
            'total_compras' => $compras['total'],
            'num_compras' => count($this->compras),

            // modelos 303 y 130, según contabilidad
            'iva_repercutido' => $ivaRepercutido,
            'iva_soportado' => $ivaSoportado,
            'gastos_deducibles' => $gastos,
            'iva_a_pagar' => round($ivaRepercutido - $ivaSoportado, 2),
            'beneficio_neto' => round($ventas['neto'] - $gastos, 2),
            'contabilidad_disponible' => $hayContabilidad,
        ];
    }

    private function sumar(array $filas, array $campos): array
    {
        $totales = [];
        foreach ($campos as $campo) {
            $totales[$campo] = round(array_sum(array_map('floatval', array_column($filas, $campo))), 2);
        }

        return $totales;
    }
}
