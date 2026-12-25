<?php

/**
 * Tuxxedo Engine
 *
 * This file is part of the Tuxxedo Engine framework and is licensed under
 * the MIT license.
 *
 * Copyright (C) 2026 Kalle Sommer Nielsen <kalle@php.net>
 */

declare(strict_types=1);

namespace Fixture\Model\BehaviorValidation;

use Support\Model\SentinelBehavior;
use Tuxxedo\Model\Attribute\Column\CreatedAt;
use Tuxxedo\Model\Attribute\Column\Integer;
use Tuxxedo\Model\Attribute\Column\Varchar;
use Tuxxedo\Model\Attribute\Relation\HasMany;
use Tuxxedo\Model\Attribute\Relation\MorphTo;
use Tuxxedo\Model\Attribute\Table;
use Tuxxedo\Model\CascadeAction;
use Tuxxedo\Model\Relation;
use Tuxxedo\Temporal\InstantInterface;
use Tuxxedo\Validator\Rule\NotEqualTo\NotEqualToRule;
use Tuxxedo\Validator\Rule\NotNull\NotNullRule;

#[Table(name: 'behavior_validated_records')]
class BehaviorValidatedRecord
{
    #[Integer(primaryKey: true, autoIncrement: true)]
    public ?int $id = null;

    #[Varchar(length: 10)]
    public string $name = '';

    #[Varchar(length: 255, behavior: SentinelBehavior::class)]
    #[NotEqualToRule(disallowed: 'changed')]
    public string $state = 'changed';

    #[CreatedAt]
    #[NotNullRule]
    public ?InstantInterface $createdAt = null;

    #[Varchar(name: 'subject_type', length: 255, nullable: true)]
    public ?string $subjectType = null;

    #[Integer(name: 'subject_id', nullable: true)]
    public ?int $subjectId = null;

    #[MorphTo(
        typeColumn: 'subject_type',
        idColumn: 'subject_id',
        onSave: CascadeAction::CASCADE,
    )]
    public ?object $subject = null;

    /**
     * @var Relation<BehaviorValidatedItem>|null
     */
    #[HasMany(related: BehaviorValidatedItem::class, foreignKey: 'record_id')]
    public ?Relation $items = null;
}
