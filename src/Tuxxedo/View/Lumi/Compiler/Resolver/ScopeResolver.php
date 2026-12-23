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

namespace Tuxxedo\View\Lumi\Compiler\Resolver;

use Tuxxedo\View\Lumi\Compiler\CompilerException;
use Tuxxedo\View\Lumi\Parser\NodeStream;
use Tuxxedo\View\Lumi\Parser\NodeStreamInterface;
use Tuxxedo\View\Lumi\Syntax\Node\ArrayAccessNode;
use Tuxxedo\View\Lumi\Syntax\Node\ArrayItemNode;
use Tuxxedo\View\Lumi\Syntax\Node\ArrayNode;
use Tuxxedo\View\Lumi\Syntax\Node\AssignmentNode;
use Tuxxedo\View\Lumi\Syntax\Node\BinaryOpNode;
use Tuxxedo\View\Lumi\Syntax\Node\BlockNode;
use Tuxxedo\View\Lumi\Syntax\Node\ConcatNode;
use Tuxxedo\View\Lumi\Syntax\Node\ConditionalBranchNode;
use Tuxxedo\View\Lumi\Syntax\Node\ConditionalNode;
use Tuxxedo\View\Lumi\Syntax\Node\DoWhileNode;
use Tuxxedo\View\Lumi\Syntax\Node\EchoNode;
use Tuxxedo\View\Lumi\Syntax\Node\ExpressionNodeInterface;
use Tuxxedo\View\Lumi\Syntax\Node\FilterCallNode;
use Tuxxedo\View\Lumi\Syntax\Node\FilterOrBitwiseOrNode;
use Tuxxedo\View\Lumi\Syntax\Node\ForNode;
use Tuxxedo\View\Lumi\Syntax\Node\FunctionCallNode;
use Tuxxedo\View\Lumi\Syntax\Node\GroupNode;
use Tuxxedo\View\Lumi\Syntax\Node\IdentifierNode;
use Tuxxedo\View\Lumi\Syntax\Node\IncludeNode;
use Tuxxedo\View\Lumi\Syntax\Node\IterableExpressionNodeInterface;
use Tuxxedo\View\Lumi\Syntax\Node\MethodCallNode;
use Tuxxedo\View\Lumi\Syntax\Node\NodeInterface;
use Tuxxedo\View\Lumi\Syntax\Node\PropertyAccessNode;
use Tuxxedo\View\Lumi\Syntax\Node\TernaryNode;
use Tuxxedo\View\Lumi\Syntax\Node\UnaryOpNode;
use Tuxxedo\View\Lumi\Syntax\Node\WhileNode;

class ScopeResolver implements ScopeResolverInterface
{
    private string $unit = '';
    private int $sequence = 0;

    /**
     * @var list<array<string, string>>
     */
    private array $scopes = [];

    public function resolve(
        NodeStreamInterface $stream,
    ): NodeStreamInterface {
        $this->unit = \substr(\hash('xxh3', \serialize($stream->nodes)), 0, 8);
        $this->sequence = 0;
        $this->scopes = [
            [],
        ];

        $nodes = [];

        foreach ($stream->nodes as $node) {
            $nodes[] = $this->node($node);
        }

        return new NodeStream(
            nodes: $nodes,
        );
    }

    /**
     * @param NodeInterface[] $nodes
     * @return NodeInterface[]
     *
     * @throws CompilerException
     */
    private function body(
        array $nodes,
    ): array {
        $this->scopes[] = [];

        try {
            $resolved = [];

            foreach ($nodes as $node) {
                $resolved[] = $this->node($node);
            }

            return $resolved;
        } finally {
            \array_pop($this->scopes);
        }
    }

    private function internalName(
        string $name,
    ): string {
        return $name . '#' . $this->unit . '#' . $this->sequence++;
    }

    private function lookup(
        string $name,
    ): string {
        for ($index = \sizeof($this->scopes) - 1; $index >= 0; $index--) {
            if (\array_key_exists($name, $this->scopes[$index])) {
                return $this->scopes[$index][$name];
            }
        }

        return $name;
    }

    /**
     * @throws CompilerException
     */
    private function node(
        NodeInterface $node,
    ): NodeInterface {
        return match (true) {
            $node instanceof AssignmentNode => $this->assignment($node),
            $node instanceof BlockNode => new BlockNode(
                name: $node->name,
                body: $this->body($node->body),
            ),
            $node instanceof ConditionalNode => $this->conditional($node),
            $node instanceof DoWhileNode => $this->doWhile($node),
            $node instanceof EchoNode => new EchoNode(
                operand: $this->expression($node->operand),
                context: $node->context,
            ),
            $node instanceof ForNode => $this->for($node),
            $node instanceof IncludeNode => new IncludeNode(
                file: $this->expression($node->file),
                scope: $node->scope !== null ? $this->array($node->scope) : null,
            ),
            $node instanceof WhileNode => new WhileNode(
                operand: $this->expression($node->operand),
                body: $this->body($node->body),
            ),
            default => $node,
        };
    }

    /**
     * @throws CompilerException
     */
    private function assignment(
        AssignmentNode $node,
    ): AssignmentNode {
        $value = $this->expression($node->value);

        if (!$node->declaration || !$node->name instanceof IdentifierNode) {
            return new AssignmentNode(
                name: $this->target($node->name),
                value: $value,
                operator: $node->operator,
                declaration: $node->declaration,
            );
        }

        $name = $node->name->name;
        $scope = \sizeof($this->scopes) - 1;

        if (\array_key_exists($name, $this->scopes[$scope])) {
            throw CompilerException::fromDuplicateLetDeclaration($name);
        }

        $this->scopes[$scope][$name] = $scope === 0 ? $name : $this->internalName($name);

        return new AssignmentNode(
            name: new IdentifierNode(
                name: $this->scopes[$scope][$name],
            ),
            value: $value,
            operator: $node->operator,
            declaration: true,
        );
    }

    /**
     * @throws CompilerException
     */
    private function conditional(
        ConditionalNode $node,
    ): ConditionalNode {
        $operand = $this->expression($node->operand);
        $body = $this->body($node->body);
        $branches = [];

        foreach ($node->branches as $branch) {
            $branches[] = new ConditionalBranchNode(
                operand: $this->expression($branch->operand),
                body: $this->body($branch->body),
            );
        }

        return new ConditionalNode(
            operand: $operand,
            body: $body,
            branches: $branches,
            else: $this->body($node->else),
        );
    }

    /**
     * @throws CompilerException
     */
    private function doWhile(
        DoWhileNode $node,
    ): DoWhileNode {
        $body = $this->body($node->body);

        return new DoWhileNode(
            operand: $this->expression($node->operand),
            body: $body,
        );
    }

    /**
     * @throws CompilerException
     */
    private function for(
        ForNode $node,
    ): ForNode {
        $iterator = $this->iterable($node->iterator);
        $bindings = [];
        $key = null;

        if ($node->key !== null) {
            $bindings[$node->key->name] = $this->internalName($node->key->name);
            $key = new IdentifierNode(
                name: $bindings[$node->key->name],
            );
        }

        $bindings[$node->value->name] = $this->internalName($node->value->name);
        $value = new IdentifierNode(
            name: $bindings[$node->value->name],
        );

        $this->scopes[] = $bindings;

        try {
            $body = $this->body($node->body);
        } finally {
            \array_pop($this->scopes);
        }

        return new ForNode(
            value: $value,
            iterator: $iterator,
            body: $body,
            key: $key,
        );
    }

    private function target(
        IdentifierNode|PropertyAccessNode|ArrayAccessNode $node,
    ): IdentifierNode|PropertyAccessNode|ArrayAccessNode {
        return match (true) {
            $node instanceof IdentifierNode => $this->identifier($node),
            $node instanceof PropertyAccessNode => $this->propertyAccess($node),
            default => $this->arrayAccess($node),
        };
    }

    private function iterable(
        IterableExpressionNodeInterface $node,
    ): IterableExpressionNodeInterface {
        return match (true) {
            $node instanceof ArrayAccessNode => $this->arrayAccess($node),
            $node instanceof ArrayNode => $this->array($node),
            $node instanceof FilterCallNode => $this->filterCall($node),
            $node instanceof FunctionCallNode => $this->functionCall($node),
            $node instanceof IdentifierNode => $this->identifier($node),
            $node instanceof MethodCallNode => $this->methodCall($node),
            $node instanceof PropertyAccessNode => $this->propertyAccess($node),
            $node instanceof TernaryNode => $this->ternary($node),
            default => $node, // @codeCoverageIgnore
        };
    }

    private function expression(
        ExpressionNodeInterface $node,
    ): ExpressionNodeInterface {
        return match (true) {
            $node instanceof IterableExpressionNodeInterface => $this->iterable($node),
            $node instanceof BinaryOpNode => new BinaryOpNode(
                left: $this->expression($node->left),
                right: $this->expression($node->right),
                operator: $node->operator,
            ),
            $node instanceof ConcatNode => new ConcatNode(
                operands: $this->expressions($node->operands),
            ),
            $node instanceof FilterOrBitwiseOrNode => $this->filterOrBitwiseOr($node),
            $node instanceof GroupNode => new GroupNode(
                operand: $this->expression($node->operand),
            ),
            $node instanceof UnaryOpNode => new UnaryOpNode(
                operand: $this->expression($node->operand),
                operator: $node->operator,
            ),
            default => $node,
        };
    }

    /**
     * @template TKey of array-key
     *
     * @param array<TKey, ExpressionNodeInterface> $nodes
     * @return array<TKey, ExpressionNodeInterface>
     */
    private function expressions(
        array $nodes,
    ): array {
        $resolved = [];

        foreach ($nodes as $key => $node) {
            $resolved[$key] = $this->expression($node);
        }

        return $resolved;
    }

    private function identifier(
        IdentifierNode $node,
    ): IdentifierNode {
        $name = $this->lookup($node->name);

        if ($name === $node->name) {
            return $node;
        }

        return new IdentifierNode(
            name: $name,
        );
    }

    private function arrayAccess(
        ArrayAccessNode $node,
    ): ArrayAccessNode {
        return new ArrayAccessNode(
            array: $this->expression($node->array),
            key: $node->key !== null ? $this->expression($node->key) : null,
        );
    }

    private function array(
        ArrayNode $node,
    ): ArrayNode {
        $items = [];

        foreach ($node->items as $item) {
            $items[] = new ArrayItemNode(
                value: $this->expression($item->value),
                key: $item->key !== null ? $this->expression($item->key) : null,
            );
        }

        return new ArrayNode(
            items: $items,
        );
    }

    private function filterCall(
        FilterCallNode $node,
    ): FilterCallNode {
        return new FilterCallNode(
            left: $this->expression($node->left),
            name: $node->name,
            arguments: $this->expressions($node->arguments),
        );
    }

    private function functionCall(
        FunctionCallNode $node,
    ): FunctionCallNode {
        return new FunctionCallNode(
            name: $node->name,
            arguments: $this->expressions($node->arguments),
            dispatch: $node->dispatch,
        );
    }

    private function methodCall(
        MethodCallNode $node,
    ): MethodCallNode {
        return new MethodCallNode(
            caller: $this->expression($node->caller),
            name: $node->name,
            arguments: $this->expressions($node->arguments),
            nullSafe: $node->nullSafe,
        );
    }

    private function propertyAccess(
        PropertyAccessNode $node,
    ): PropertyAccessNode {
        return new PropertyAccessNode(
            accessor: $this->expression($node->accessor),
            property: $node->property,
            nullSafe: $node->nullSafe,
        );
    }

    private function ternary(
        TernaryNode $node,
    ): TernaryNode {
        return new TernaryNode(
            condition: $this->expression($node->condition),
            then: $node->then !== null ? $this->expression($node->then) : null,
            else: $this->expression($node->else),
        );
    }

    private function filterOrBitwiseOr(
        FilterOrBitwiseOrNode $node,
    ): FilterOrBitwiseOrNode {
        if (!$node->right instanceof IdentifierNode) {
            return new FilterOrBitwiseOrNode(
                left: $this->expression($node->left),
                right: $this->expression($node->right),
            );
        }

        $variable = $this->identifier($node->right);

        return new FilterOrBitwiseOrNode(
            left: $this->expression($node->left),
            right: $node->right,
            variable: $variable !== $node->right ? $variable : null,
        );
    }
}
