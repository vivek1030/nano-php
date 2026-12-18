<?php

declare(strict_types=1);

namespace App\Entities;

use App\Core\Database\Attributes\Column;
use App\Core\Database\Attributes\CreatedAt;
use App\Core\Database\Attributes\Entity;
use App\Core\Database\Attributes\GeneratedValue;
use App\Core\Database\Attributes\Id;
use App\Core\Database\Attributes\Table;
use App\Core\Database\Attributes\UpdatedAt;
use DateTimeImmutable;

#[Entity]
#[Table(name: 'todos')]
final class Todo
{
    #[Id]
    #[GeneratedValue]
    public ?int $id = null;

    #[Column(length: 140, nullable: false)]
    public string $title;

    #[Column(type: 'text', nullable: true)]
    public ?string $description = null;

    #[Column(type: 'boolean', nullable: false)]
    public bool $completed = false;

    #[Column(length: 20, nullable: false)]
    public string $priority = 'medium';

    #[CreatedAt]
    public ?DateTimeImmutable $createdAt = null;

    #[UpdatedAt]
    public ?DateTimeImmutable $updatedAt = null;
}
