<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Out\Persistence\MySQL;

use App\Application\Port\In\Batch\LimaTime;
use App\Application\Port\In\Package\ListPackagesResult;
use App\Application\Port\Out\Persistence\PackageDetail;
use App\Application\Port\Out\Persistence\PackageQueryRepository;
use App\Domain\Package\Coordinates;
use App\Domain\Package\DeliveryEstimate;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

final readonly class MySqlPackageQueryRepository implements PackageQueryRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function searchBySede(
        ?int $sedeId,
        ?string $search,
        ?string $status,
        ?string $from,
        ?string $to,
        int $page,
        int $perPage,
    ): ListPackagesResult {
        $query = $this->connection->table('paquetes as p')
            ->join('estados_paquete as e', 'e.id', '=', 'p.estado_actual_id')
            ->join('distritos as d', 'd.ubigeo', '=', 'p.ubigeo_destino');
        // null = todas las sedes (solo el administrador llega aquí sin sede).
        if ($sedeId !== null) {
            $query->where('p.id_sede', $sedeId);
        }

        if ($search !== null) {
            $like = addcslashes($search, '\\%_');
            $query->where(static function (Builder $q) use ($like): void {
                $q->where('p.tracking_id', 'like', $like . '%')
                    ->orWhere('p.destinatario_dni', 'like', $like . '%')
                    ->orWhere('p.destinatario_nombres', 'like', '%' . $like . '%');
            });
        }
        if ($status !== null) {
            $query->where('e.codigo', $status);
        }
        if ($from !== null) {
            $query->where('p.fecha_ingreso', '>=', $this->dayBoundaryUtc($from));
        }
        if ($to !== null) {
            // Incluye todo el día "hasta".
            $query->where('p.fecha_ingreso', '<', $this->dayBoundaryUtc($to, nextDay: true));
        }

        $total = (clone $query)->count();

        $rows = $query
            ->join('clientes as c', 'c.id', '=', 'p.id_remitente')
            ->orderByDesc('p.fecha_ingreso')
            ->orderByDesc('p.id')
            ->forPage($page, $perPage)
            ->get([
                'p.id',
                'p.tracking_id',
                'p.id_sede',
                'c.tipo_documento as remitente_tipo_documento',
                'c.numero_documento as remitente_numero_documento',
                'c.nombres_razon_social as remitente_nombres',
                'p.destinatario_nombres',
                'p.destinatario_dni',
                'p.ubigeo_destino',
                'd.nombre_mostrado as distrito',
                'p.peso_kg',
                'p.costo_estimado',
                'e.codigo as estado_codigo',
                'e.nombre as estado_nombre',
                'p.id_lote',
                'p.orden_parada',
                'p.fecha_ingreso',
            ]);

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id' => (int) $row->id,
                'tracking_id' => $row->tracking_id,
                // Necesario para el administrador, que puede ver paquetes de varias sedes en la misma lista.
                'id_sede' => (int) $row->id_sede,
                'remitente' => [
                    'nombres' => $row->remitente_nombres,
                    // "dni" lo pide el front; si el remitente es empresa, aquí va su RUC (ver tipo_documento).
                    'dni' => $row->remitente_numero_documento,
                    'tipo_documento' => $row->remitente_tipo_documento,
                    'numero_documento' => $row->remitente_numero_documento,
                ],
                'destinatario' => [
                    'nombres' => $row->destinatario_nombres,
                    'dni' => $row->destinatario_dni,
                ],
                'destino' => [
                    'ubigeo' => $row->ubigeo_destino,
                    'distrito' => $row->distrito,
                ],
                'peso_kg' => (float) $row->peso_kg,
                'costo_estimado' => (string) $row->costo_estimado,
                'estado' => [
                    'codigo' => $row->estado_codigo,
                    'nombre' => $row->estado_nombre,
                ],
                'id_lote' => $row->id_lote === null ? null : (int) $row->id_lote,
                'orden_parada' => $row->orden_parada === null ? null : (int) $row->orden_parada,
                'fecha_ingreso' => $this->formatDate($row->fecha_ingreso),
            ];
        }

        return new ListPackagesResult($items, $total, $page, $perPage);
    }

    public function findDetail(int $packageId): ?PackageDetail
    {
        $row = $this->connection->table('paquetes as p')
            ->join('estados_paquete as e', 'e.id', '=', 'p.estado_actual_id')
            ->join('distritos as d', 'd.ubigeo', '=', 'p.ubigeo_destino')
            ->join('sedes as s', 's.id', '=', 'p.id_sede')
            ->join('clientes as c', 'c.id', '=', 'p.id_remitente')
            ->leftJoin('lotes as l', 'l.id', '=', 'p.id_lote')
            ->leftJoin('tipos_vehiculo as v', 'v.id', '=', 'l.id_tipo_vehiculo')
            ->leftJoin('usuarios as u', 'u.id', '=', 'l.id_conductor')
            ->where('p.id', $packageId)
            ->first([
                'p.id',
                'p.tracking_id',
                'p.id_sede',
                's.nombre as sede_nombre',
                'e.codigo as estado_codigo',
                'e.nombre as estado_nombre',
                'p.destinatario_nombres',
                'p.destinatario_dni',
                'p.destinatario_celular',
                'p.destinatario_correo',
                'p.ubigeo_destino',
                'd.nombre_mostrado as distrito',
                'p.tipo_via',
                'p.nombre_via',
                'p.numero',
                'p.manzana',
                'p.lote_predio',
                'p.referencia',
                'p.destino_lat',
                'p.destino_lng',
                'p.peso_kg',
                'p.largo_cm',
                'p.ancho_cm',
                'p.alto_cm',
                'p.costo_estimado',
                'c.tipo_documento as remitente_tipo_documento',
                'c.numero_documento as remitente_numero_documento',
                'c.nombres_razon_social as remitente_nombres',
                'c.celular as remitente_celular',
                'c.correo as remitente_correo',
                'p.id_lote',
                'l.codigo as lote_codigo',
                'l.estado as lote_estado',
                'v.id as vehiculo_id',
                'v.codigo as vehiculo_codigo',
                'v.nombre as vehiculo_nombre',
                'l.id_conductor',
                'u.nombres as conductor_nombres',
                'u.placa as conductor_placa',
                'p.orden_parada',
                'p.fecha_ingreso',
            ]);

        if ($row === null) {
            return null;
        }

        $data = [
            'id' => (int) $row->id,
            'tracking_id' => $row->tracking_id,
            'sede' => ['id' => (int) $row->id_sede, 'nombre' => $row->sede_nombre],
            'estado' => ['codigo' => $row->estado_codigo, 'nombre' => $row->estado_nombre],
            'destinatario' => [
                'nombres' => $row->destinatario_nombres,
                'dni' => $row->destinatario_dni,
                'celular' => $row->destinatario_celular,
                'correo' => $row->destinatario_correo,
            ],
            'direccion' => [
                'ubigeo' => $row->ubigeo_destino,
                'distrito' => $row->distrito,
                'tipo_via' => $row->tipo_via,
                'nombre_via' => $row->nombre_via,
                'numero' => $row->numero,
                'manzana' => $row->manzana,
                'lote' => $row->lote_predio,
                'referencia' => $row->referencia,
                'coordenadas' => Coordinates::toArray($row->destino_lat, $row->destino_lng),
            ],
            'medidas' => [
                'peso_kg' => (float) $row->peso_kg,
                'largo_cm' => (float) $row->largo_cm,
                'ancho_cm' => (float) $row->ancho_cm,
                'alto_cm' => (float) $row->alto_cm,
            ],
            'costo_estimado' => (string) $row->costo_estimado,
            'vehiculo' => $row->vehiculo_id === null ? null : [
                'id' => (int) $row->vehiculo_id,
                'codigo' => $row->vehiculo_codigo,
                'nombre' => $row->vehiculo_nombre,
            ],
            'remitente' => [
                'tipo_documento' => $row->remitente_tipo_documento,
                'numero_documento' => $row->remitente_numero_documento,
                'nombres' => $row->remitente_nombres,
                'celular' => $row->remitente_celular,
                'correo' => $row->remitente_correo,
            ],
            'lote' => $row->id_lote === null ? null : [
                'id' => (int) $row->id_lote,
                'codigo' => $row->lote_codigo,
                'estado' => $row->lote_estado,
                'orden_parada' => $row->orden_parada === null ? null : (int) $row->orden_parada,
                'conductor' => $row->id_conductor === null ? null : [
                    'id' => (int) $row->id_conductor,
                    'nombres' => $row->conductor_nombres,
                    'placa' => $row->conductor_placa,
                ],
            ],
            'fecha_ingreso' => $this->formatDate($row->fecha_ingreso),
            'fecha_estimada_entrega' => $this->estimatedDelivery($row->fecha_ingreso),
        ];

        return new PackageDetail(
            (int) $row->id_sede,
            $row->id_conductor === null ? null : (int) $row->id_conductor,
            $row->lote_estado,
            $data,
            $this->historyOf($packageId),
        );
    }

    /** @return list<array<string, mixed>> */
    private function historyOf(int $packageId): array
    {
        $rows = $this->connection->table('historial_estados as h')
            ->join('estados_paquete as en', 'en.id', '=', 'h.estado_nuevo_id')
            ->leftJoin('estados_paquete as ea', 'ea.id', '=', 'h.estado_anterior_id')
            ->join('usuarios as u', 'u.id', '=', 'h.id_usuario_ejecutor')
            ->leftJoin('motivos_fallo as m', 'm.id', '=', 'h.id_motivo_fallo')
            ->where('h.id_paquete', $packageId)
            ->orderBy('h.created_at')
            ->orderBy('h.id')
            ->get([
                'ea.codigo as anterior',
                'en.codigo as nuevo',
                'en.nombre as nuevo_nombre',
                'u.nombres as usuario',
                'u.rol as usuario_rol',
                'm.codigo as motivo_codigo',
                'm.nombre as motivo_nombre',
                'h.motivo_otro',
                'h.comentario',
                'h.evidencia_key',
                'h.created_at',
            ]);

        $history = [];
        foreach ($rows as $row) {
            $history[] = [
                'estado_anterior' => $row->anterior,
                'estado_nuevo' => $row->nuevo,
                'estado_nuevo_nombre' => $row->nuevo_nombre,
                'fecha' => $this->formatDate($row->created_at),
                'usuario' => ['nombres' => $row->usuario, 'rol' => $row->usuario_rol],
                // detalle: lo que escribió el conductor al elegir "Otros"; null en los demás motivos.
                'motivo_fallo' => $row->motivo_codigo === null ? null : [
                    'codigo' => $row->motivo_codigo,
                    'nombre' => $row->motivo_nombre,
                    'detalle' => $row->motivo_otro,
                ],
                'comentario' => $row->comentario,
                // La foto se sirve aparte (#10); aquí solo se indica si existe, sin exponer su ubicación.
                'tiene_evidencia' => $row->evidencia_key !== null,
            ];
        }

        return $history;
    }

    public function findPublicTracking(string $trackingId): ?array
    {
        // Solo se seleccionan columnas públicas: ningún dato personal sale de la BD.
        $row = $this->connection->table('paquetes as p')
            ->join('estados_paquete as e', 'e.id', '=', 'p.estado_actual_id')
            ->join('distritos as d', 'd.ubigeo', '=', 'p.ubigeo_destino')
            ->leftJoin('lotes as l', 'l.id', '=', 'p.id_lote')
            ->where('p.tracking_id', $trackingId)
            ->first([
                'p.id',
                'p.tracking_id',
                'e.codigo as estado_codigo',
                'e.nombre as estado_nombre',
                'd.nombre_mostrado as distrito',
                'p.fecha_ingreso',
                'l.despachado_at',
            ]);

        if ($row === null) {
            return null;
        }

        $events = $this->connection->table('historial_estados as h')
            ->join('estados_paquete as en', 'en.id', '=', 'h.estado_nuevo_id')
            ->leftJoin('motivos_fallo as m', 'm.id', '=', 'h.id_motivo_fallo')
            ->where('h.id_paquete', $row->id)
            ->orderBy('h.created_at')
            ->orderBy('h.id')
            ->get(['en.codigo', 'en.nombre', 'm.nombre as motivo', 'h.created_at']);

        $timeline = [];
        foreach ($events as $event) {
            $timeline[] = [
                'estado' => $event->codigo,
                'nombre' => $event->nombre,
                'fecha' => $this->formatDate($event->created_at),
                // Motivo genérico del catálogo; el comentario libre del conductor no se publica.
                'motivo' => $event->motivo,
            ];
        }

        return [
            'tracking_id' => $row->tracking_id,
            'estado' => ['codigo' => $row->estado_codigo, 'nombre' => $row->estado_nombre],
            'destino' => ['distrito' => $row->distrito],
            'fecha_ingreso' => $this->formatDate($row->fecha_ingreso),
            // Cuándo se asignó su lote a un conductor; null mientras sigue en almacén.
            'fecha_despacho' => $row->despachado_at === null ? null : $this->formatDate($row->despachado_at),
            'fecha_estimada_entrega' => $this->estimatedDelivery($row->fecha_ingreso),
            'linea_de_tiempo' => $timeline,
        ];
    }

    private function estimatedDelivery(string $registeredAt): string
    {
        return LimaTime::format(DeliveryEstimate::from(new DateTimeImmutable($registeredAt, new DateTimeZone('UTC'))));
    }

    /** Los filtros representan dias de Lima, pero la BD guarda UTC. */
    private function dayBoundaryUtc(string $date, bool $nextDay = false): string
    {
        $boundary = new DateTimeImmutable($date . ' 00:00:00', new DateTimeZone('America/Lima'));
        if ($nextDay) {
            $boundary = $boundary->modify('+1 day');
        }

        return $boundary->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private function formatDate(string $date): string
    {
        return LimaTime::format(new DateTimeImmutable($date, new DateTimeZone('UTC')));
    }
}
