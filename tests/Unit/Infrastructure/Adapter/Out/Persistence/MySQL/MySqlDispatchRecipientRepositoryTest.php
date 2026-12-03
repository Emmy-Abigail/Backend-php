<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Adapter\Out\Persistence\MySQL;

use App\Infrastructure\Adapter\Out\Persistence\MySQL\MySqlDispatchRecipientRepository;
use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\TestCase;

/** Ejecuta consultas reales en SQLite en memoria; no accede a la BD del proyecto. */
final class MySqlDispatchRecipientRepositoryTest extends TestCase
{
    public function test_devuelve_solo_los_destinatarios_con_correo_del_lote_en_orden_de_ruta(): void
    {
        $capsule = new Capsule();
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $db = $capsule->getConnection();
        $db->unprepared('CREATE TABLE paquetes (id INTEGER PRIMARY KEY, id_lote INTEGER, orden_parada INTEGER, tracking_id TEXT, destinatario_nombres TEXT, destinatario_correo TEXT)');
        $db->table('paquetes')->insert([
            ['id' => 1, 'id_lote' => 210, 'orden_parada' => 2, 'tracking_id' => 'TRK0001', 'destinatario_nombres' => 'Luis Rojas', 'destinatario_correo' => 'luis@example.com'],
            ['id' => 2, 'id_lote' => 210, 'orden_parada' => 1, 'tracking_id' => 'TRK0002', 'destinatario_nombres' => 'Maria Quispe', 'destinatario_correo' => 'maria@example.com'],
            ['id' => 3, 'id_lote' => 210, 'orden_parada' => 3, 'tracking_id' => 'TRK0003', 'destinatario_nombres' => 'Sin Correo', 'destinatario_correo' => null],
            ['id' => 4, 'id_lote' => 210, 'orden_parada' => 4, 'tracking_id' => 'TRK0004', 'destinatario_nombres' => 'Correo Vacio', 'destinatario_correo' => ''],
            ['id' => 5, 'id_lote' => 999, 'orden_parada' => 1, 'tracking_id' => 'TRK0005', 'destinatario_nombres' => 'Otro Lote', 'destinatario_correo' => 'otro@example.com'],
        ]);

        $recipients = (new MySqlDispatchRecipientRepository($db))->recipientsOf(210);

        self::assertSame([
            ['nombres' => 'Maria Quispe', 'correo' => 'maria@example.com', 'tracking' => 'TRK0002'],
            ['nombres' => 'Luis Rojas', 'correo' => 'luis@example.com', 'tracking' => 'TRK0001'],
        ], $recipients);
    }
}
