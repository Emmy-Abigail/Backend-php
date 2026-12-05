<?php

declare(strict_types=1);

namespace App\Application\Port\Out\Persistence;

use App\Domain\User\User;

interface UserRepository
{
    public function findByEmail(string $email): ?User;

    public function findById(int $id): ?User;

    /**
     * @return list<User>
     */
    public function findAll(?string $role = null, ?int $idSede = null): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function findAllWithDetails(?string $role = null, ?int $idSede = null): array;

    public function existsByEmail(string $email): bool;

    public function existsByDni(string $dni): bool;

    public function existsByPlaca(string $placa): bool;

    public function create(
        string $names,
        string $dni,
        string $email,
        ?string $phone,
        string $passwordHash,
        string $role,
        ?int $idSede,
        ?int $idTipoVehiculo,
        ?string $placa = null,
    ): User;

    public function deleteById(int $userId): void;

    public function updatePassword(int $userId, string $newPasswordHash, bool $mustChangePassword = false): void;

    public function updateStatus(int $userId, bool $active): void;

    /** true si el conductor tiene algún lote ASIGNADO o EN_RUTA (aún no cerrado). */
    public function hasPendingBatches(int $driverId): bool;
}