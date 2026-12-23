<?php
/**
 * Plugin LibroIVA para FacturaScripts
 *
 * Suma el debe/haber de un grupo de subcuentas (por prefijo de código) de una
 * empresa y un periodo, leyendo los asientos en vez de las facturas. Necesario
 * porque el importe real de IVA o de un gasto puede haberse ajustado en el
 * asiento (p.ej. prorrata de IVA) y no coincidir con la factura de origen.
 */

namespace FacturaScripts\Plugins\LibroIVA\Lib\LibroIVA;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Dinamic\Model\Asiento;

class CuentaTotales
{
    /** @var DataBase */
    private $db;

    /** @var string Condiciones comunes sobre la tabla asientos (alias a) */
    private $filtro;

    public function __construct(DataBase $db, int $idempresa, string $fechaInicio, string $fechaFin)
    {
        $this->db = $db;

        // Apertura, cierre y regularización de PyG traspasan saldos enteros: no son
        // movimientos del trimestre.
        $especiales = implode(',', array_map([$db, 'var2str'], [
            Asiento::OPERATION_OPENING,
            Asiento::OPERATION_CLOSING,
            Asiento::OPERATION_REGULARIZATION,
        ]));

        $this->filtro = 'a.idempresa = ' . $db->var2str($idempresa)
            . ' AND a.fecha >= ' . $db->var2str($fechaInicio)
            . ' AND a.fecha <= ' . $db->var2str($fechaFin)
            . ' AND (a.operacion IS NULL OR a.operacion NOT IN (' . $especiales . '))';

        // El asiento de regularización de IVA deja a cero la 477 y la 472 al cerrar el
        // trimestre. No lleva ninguna marca en 'operacion': se reconoce por su tabla.
        if ($db->tableExists('regularizacionimpuestos')) {
            $this->filtro .= ' AND NOT EXISTS (SELECT 1 FROM regularizacionimpuestos r'
                . ' WHERE r.idasiento = a.idasiento)';
        }
    }

    /**
     * ¿Hay algún movimiento contable en el periodo? Sirve para no mostrar ceros
     * falsos cuando la contabilidad no está disponible.
     */
    public function hayAsientos(): bool
    {
        return !empty($this->db->select('SELECT a.idasiento FROM asientos a WHERE ' . $this->filtro . ' LIMIT 1'));
    }

    /**
     * Saldo acreedor (haber - debe): para cuentas de pasivo/ingreso, como la 477 (IVA repercutido).
     */
    public function saldoAcreedor(string $prefijo, array $excluirPrefijos = []): float
    {
        return round(0 - $this->saldo($prefijo, $excluirPrefijos), 2);
    }

    /**
     * Saldo deudor (debe - haber): para cuentas de activo/gasto, como la 472 (IVA soportado) o el grupo 6.
     */
    public function saldoDeudor(string $prefijo, array $excluirPrefijos = []): float
    {
        return round($this->saldo($prefijo, $excluirPrefijos), 2);
    }

    /**
     * @param string $prefijo Código de cuenta o subcuenta, p.ej. '477', '472', '6'
     * @param string[] $excluirPrefijos Subcuentas a excluir aunque empiecen por $prefijo, p.ej. ['678']
     */
    private function saldo(string $prefijo, array $excluirPrefijos): float
    {
        $sql = 'SELECT COALESCE(SUM(p.debe), 0) AS debe, COALESCE(SUM(p.haber), 0) AS haber'
            . ' FROM partidas p JOIN asientos a ON a.idasiento = p.idasiento'
            . ' WHERE ' . $this->filtro
            . ' AND p.codsubcuenta LIKE ' . $this->db->var2str($prefijo . '%');
        foreach ($excluirPrefijos as $excluir) {
            $sql .= ' AND p.codsubcuenta NOT LIKE ' . $this->db->var2str($excluir . '%');
        }

        $row = $this->db->select($sql)[0] ?? [];
        return (float)($row['debe'] ?? 0) - (float)($row['haber'] ?? 0);
    }
}
