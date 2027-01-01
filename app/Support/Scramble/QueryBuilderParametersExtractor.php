<?php

declare(strict_types=1);

namespace App\Support\Scramble;

use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\Generator\Types\Type;
use Dedoc\Scramble\Support\OperationExtensions\ParameterExtractor\ParameterExtractor;
use Dedoc\Scramble\Support\OperationExtensions\RulesExtractor\ParametersExtractionResult;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Support\Collection;
use LogicException;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;

class QueryBuilderParametersExtractor implements ParameterExtractor
{
    public function handle(RouteInfo $routeInfo, array $parameterExtractionResults): array
    {
        $action = $routeInfo->actionNode();

        if ($action === null) {
            return $parameterExtractionResults;
        }

        $validatedParameters = collect($parameterExtractionResults)
            ->flatMap(fn (ParametersExtractionResult $result): array => $result->parameters)
            ->pluck('name');

        $filters = $this->allowedNames($action, 'allowedFilters')
            ->reject(fn (string $filter): bool => $validatedParameters->contains("filter.{$filter}"));
        $includes = $this->allowedNames($action, 'allowedIncludes');
        $sorts = $this->allowedNames($action, 'allowedSorts');

        $parameters = $filters
            ->map(fn (string $filter): Parameter => $this->queryParameter("filter[{$filter}]", new StringType))
            ->values()
            ->all();

        if ($includes->isNotEmpty()) {
            $parameters[] = $this->queryParameter('include', new StringType, "Related resources to return, comma-separated: {$this->codeList($includes)}.");
        }

        if ($sorts->isNotEmpty()) {
            $parameters[] = $this->queryParameter('sort', new StringType, "Sort fields, comma-separated: {$this->codeList($sorts)}. Prefix a field with `-` for descending order.");
        }

        if ($this->methodCalls($action, 'jsonPaginate')->isNotEmpty()) {
            $maxPageSize = config('json-api-paginate.max_results');
            $pageSize = (new IntegerType)->default(config('json-api-paginate.default_size'));

            $parameters[] = $this->queryParameter('page[size]', $pageSize, "Page size, at most {$maxPageSize}.");
            $parameters[] = $this->queryParameter('page[number]', new IntegerType, 'Page to return, starting at 1.');
        }

        return [...$parameterExtractionResults, new ParametersExtractionResult($parameters)];
    }

    /**
     * @return Collection<int, string>
     */
    private function allowedNames(FunctionLike $action, string $method): Collection
    {
        return $this->methodCalls($action, $method)
            ->flatMap(fn (MethodCall $call): array => $call->getArgs())
            ->flatMap(fn (Arg $argument): array => $argument->value instanceof Array_
                ? array_column($argument->value->items, 'value')
                : [$argument->value])
            ->map(fn (Expr $allowed): Expr => $allowed instanceof StaticCall ? $allowed->getArgs()[0]->value : $allowed)
            ->map(fn (Expr $name): string => $name instanceof String_
                ? $name->value
                : throw new LogicException("Cannot document {$method}() on line {$name->getStartLine()}: use literal names."));
    }

    /**
     * @return Collection<int, MethodCall>
     */
    private function methodCalls(FunctionLike $action, string $method): Collection
    {
        return collect((new NodeFinder)->findInstanceOf([$action], MethodCall::class))
            ->filter(fn (MethodCall $call): bool => $call->name instanceof Identifier && $call->name->name === $method);
    }

    private function queryParameter(string $name, Type $type, string $description = ''): Parameter
    {
        return Parameter::make($name, 'query')
            ->description($description)
            ->setSchema(Schema::fromType($type));
    }

    /**
     * @param  Collection<int, string>  $names
     */
    private function codeList(Collection $names): string
    {
        return $names->map(fn (string $name): string => "`{$name}`")->implode(', ');
    }
}
