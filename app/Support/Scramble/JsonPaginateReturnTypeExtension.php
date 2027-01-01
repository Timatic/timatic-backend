<?php

declare(strict_types=1);

namespace App\Support\Scramble;

use Dedoc\Scramble\Infer\Extensions\AnyMethodReturnTypeExtension;
use Dedoc\Scramble\Infer\Extensions\Event\AnyMethodCallEvent;
use Dedoc\Scramble\Support\Type\Generic;
use Dedoc\Scramble\Support\Type\IntegerType;
use Dedoc\Scramble\Support\Type\Type;
use Dedoc\Scramble\Support\Type\UnknownType;
use Illuminate\Pagination\LengthAwarePaginator;

class JsonPaginateReturnTypeExtension implements AnyMethodReturnTypeExtension
{
    public function getMethodReturnType(AnyMethodCallEvent $event): ?Type
    {
        return $event->name === 'jsonPaginate'
            ? new Generic(LengthAwarePaginator::class, [new IntegerType, new UnknownType])
            : null;
    }
}
