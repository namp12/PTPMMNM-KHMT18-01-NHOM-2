<?php

namespace App\Models;

use App\Config\Database;
use PDO;

class UserModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function getAll(): array
    {
        $stmt = $this->db->query("
            SELECT id, username, full_name, role, is_active, created_at
            FROM users
            ORDER BY id ASC
        ");
        return $stmt->fetchAll();
    }

    public function create(string $username, string $passwordPlain, string $fullName, string $role): int
    {
        $hash = password_hash($passwordPlain, PASSWORD_BCRYPT);
        $stmt = $this->db->prepare("
            INSERT INTO users (username, password_hash, full_name, role, is_active)
            VALUES (:u, :p, :fn, :r, 1)
        ");
        $stmt->execute([
            ':u'  => $username,
            ':p'  => $hash,
            ':fn' => $fullName,
            ':r'  => $role,
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function toggleActive(int $id, bool $isActive): bool
    {
        $stmt = $this->db->prepare("UPDATE users SET is_active = :active WHERE id = :id");
        return $stmt->execute([
            ':active' => $isActive ? 1 : 0,
            ':id'     => $id,
        ]);
    }

    public function resetPassword(int $id, string $newPasswordPlain): bool
    {
        $hash = password_hash($newPasswordPlain, PASSWORD_BCRYPT);
        $stmt = $this->db->prepare("UPDATE users SET password_hash = :p WHERE id = :id");
        return $stmt->execute([
            ':p'  => $hash,
            ':id' => $id,
        ]);
    }
}
