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

namespace Unit\View\Lumi\Compiler\Resolver;

use PHPUnit\Framework\TestCase;
use Tuxxedo\View\Lumi\Compiler\CompilerException;
use Tuxxedo\View\Lumi\Compiler\Resolver\ScopeResolver;
use Tuxxedo\View\Lumi\LumiEngine;
use Tuxxedo\View\Lumi\Parser\NodeStream;
use Tuxxedo\View\Lumi\Syntax\Node\AssignmentNode;
use Tuxxedo\View\Lumi\Syntax\Node\BinaryOpNode;
use Tuxxedo\View\Lumi\Syntax\Node\BlockNode;
use Tuxxedo\View\Lumi\Syntax\Node\ConcatNode;
use Tuxxedo\View\Lumi\Syntax\Node\ConditionalNode;
use Tuxxedo\View\Lumi\Syntax\Node\DoWhileNode;
use Tuxxedo\View\Lumi\Syntax\Node\EchoNode;
use Tuxxedo\View\Lumi\Syntax\Node\FilterOrBitwiseOrNode;
use Tuxxedo\View\Lumi\Syntax\Node\ForNode;
use Tuxxedo\View\Lumi\Syntax\Node\IdentifierNode;
use Tuxxedo\View\Lumi\Syntax\Node\LiteralNode;
use Tuxxedo\View\Lumi\Syntax\Node\NodeInterface;
use Tuxxedo\View\Lumi\Syntax\Node\WhileNode;
use Tuxxedo\View\Lumi\Syntax\Operator\AssignmentSymbol;

class ScopeResolverTest extends TestCase
{
    private const string MANGLED = '/\A%s#[0-9a-f]{8}#%d\z/';

    /**
     * @return NodeInterface[]
     */
    private function resolve(
        string $source,
    ): array {
        return (new ScopeResolver())->resolve(
            LumiEngine::createDefault()->parseByString($source),
        )->nodes;
    }

    /**
     * @return list<string>
     */
    private function identifiers(
        mixed $value,
    ): array {
        if ($value instanceof IdentifierNode) {
            return [
                $value->name,
            ];
        }

        if ($value instanceof NodeInterface) {
            $value = \get_object_vars($value);
        }

        if (!\is_array($value)) {
            return [];
        }

        $names = [];

        foreach ($value as $item) {
            $names = [
                ...$names,
                ...$this->identifiers($item),
            ];
        }

        return $names;
    }

    private static function assertMangled(
        string $name,
        int $sequence,
        string $actual,
    ): void {
        self::assertMatchesRegularExpression(\sprintf(self::MANGLED, $name, $sequence), $actual);
    }

    private static function echoName(
        NodeInterface $node,
    ): string {
        self::assertInstanceOf(EchoNode::class, $node);
        self::assertInstanceOf(IdentifierNode::class, $node->operand);

        return $node->operand->name;
    }

    public function testTopLevelLetKeepsItsName(): void
    {
        $nodes = $this->resolve('{% let x = 1 %}{! x !}');

        self::assertInstanceOf(AssignmentNode::class, $nodes[0]);
        self::assertInstanceOf(IdentifierNode::class, $nodes[0]->name);
        self::assertSame('x', $nodes[0]->name->name);
        self::assertTrue($nodes[0]->declaration);
        self::assertSame('x', self::echoName($nodes[1]));
    }

    public function testLetInABranchShadowsTheOuterVariable(): void
    {
        $nodes = $this->resolve('{% set name = 1 %}{% if a %}{% let name = 2 %}{! name !}{% elseif b %}{! name !}{% else %}{! name !}{% endif %}{! name !}');
        $conditional = $nodes[1];

        self::assertInstanceOf(ConditionalNode::class, $conditional);
        self::assertInstanceOf(AssignmentNode::class, $conditional->body[0]);
        self::assertInstanceOf(IdentifierNode::class, $conditional->body[0]->name);
        self::assertMangled('name', 0, $conditional->body[0]->name->name);
        self::assertSame($conditional->body[0]->name->name, self::echoName($conditional->body[1]));
        self::assertSame('name', self::echoName($conditional->branches[0]->body[0]));
        self::assertSame('name', self::echoName($conditional->else[0]));
        self::assertSame('name', self::echoName($nodes[2]));
    }

    public function testReadingBeforeTheDeclarationResolvesToTheOuterVariable(): void
    {
        $nodes = $this->resolve('{% if a %}{! x !}{% let x = x %}{! x !}{% endif %}');
        $body = $nodes[0] instanceof ConditionalNode ? $nodes[0]->body : [];

        self::assertSame('x', self::echoName($body[0]));
        self::assertInstanceOf(AssignmentNode::class, $body[1]);
        self::assertInstanceOf(IdentifierNode::class, $body[1]->value);
        self::assertSame('x', $body[1]->value->name);
        self::assertMangled('x', 0, self::echoName($body[2]));
    }

    public function testSetInsideTheScopeAssignsTheBinding(): void
    {
        $nodes = $this->resolve('{% if a %}{% let n = 1 %}{% set n += 2 %}{% endif %}');
        $body = $nodes[0] instanceof ConditionalNode ? $nodes[0]->body : [];

        self::assertInstanceOf(AssignmentNode::class, $body[0]);
        self::assertInstanceOf(AssignmentNode::class, $body[1]);
        self::assertInstanceOf(IdentifierNode::class, $body[0]->name);
        self::assertInstanceOf(IdentifierNode::class, $body[1]->name);
        self::assertSame($body[0]->name->name, $body[1]->name->name);
        self::assertFalse($body[1]->declaration);
    }

    public function testForVariablesAreScopedToTheLoop(): void
    {
        $nodes = $this->resolve('{% for v, k in items %}{! k ~ v !}{% let v = 1 %}{! v !}{% endfor %}{! v !}');
        $for = $nodes[0];

        self::assertInstanceOf(ForNode::class, $for);
        self::assertNotNull($for->key);
        self::assertInstanceOf(IdentifierNode::class, $for->iterator);
        self::assertSame('items', $for->iterator->name);
        self::assertMangled('k', 0, $for->key->name);
        self::assertMangled('v', 1, $for->value->name);
        self::assertInstanceOf(EchoNode::class, $for->body[0]);
        self::assertInstanceOf(BinaryOpNode::class, $for->body[0]->operand);
        self::assertSame(
            [
                $for->key->name,
                $for->value->name,
            ],
            $this->identifiers($for->body[0]->operand),
        );

        self::assertMangled('v', 2, self::echoName($for->body[2]));
        self::assertSame('v', self::echoName($nodes[1]));
    }

    public function testLoopConditionsResolveInTheEnclosingScope(): void
    {
        $nodes = $this->resolve('{% while n %}{% let n = 0 %}{% endwhile %}{% do %}{% let m = 1 %}{% while m %}');

        self::assertInstanceOf(WhileNode::class, $nodes[0]);
        self::assertSame(
            [
                'n',
            ],
            $this->identifiers($nodes[0]->operand),
        );

        self::assertInstanceOf(DoWhileNode::class, $nodes[1]);
        self::assertSame(
            [
                'm',
            ],
            $this->identifiers($nodes[1]->operand),
        );

        self::assertInstanceOf(AssignmentNode::class, $nodes[1]->body[0]);
        self::assertInstanceOf(IdentifierNode::class, $nodes[1]->body[0]->name);
        self::assertMangled('m', 1, $nodes[1]->body[0]->name->name);
    }

    public function testBlockBodiesAreScopes(): void
    {
        $nodes = $this->resolve('{% block content %}{% let x = 1 %}{! x !}{% endblock %}');

        self::assertInstanceOf(BlockNode::class, $nodes[0]);
        self::assertSame('content', $nodes[0]->name);
        self::assertMangled('x', 0, self::echoName($nodes[0]->body[1]));
    }

    public function testEveryExpressionIsResolved(): void
    {
        $nodes = $this->resolve(
            '{% if a %}{% let x = 1 %}'
            . '{! fn(x, n: x).m(x)[x]?.p ~ x | f(x) ~ -(x) ~ [x, (x): x] ~ (x ? x : x) ~ (x ?: x) ~ x + 1 !}'
            . '{% for i in x %}{% endfor %}'
            . '{% set y.p[x] = x %}'
            . '{% set z.q = x %}'
            . '{% include("partial", ["k": x]) %}'
            . '{% include "other" %}'
            . '{% endif %}done',
        );

        $names = $this->identifiers($nodes);

        self::assertNotContains('x', $names);
        self::assertContains('a', $names);
        self::assertContains('y', $names);
    }

    public function testFilterOrBitwiseOrKeepsTheFilterNameAndResolvesTheVariable(): void
    {
        $nodes = $this->resolve('{% if a %}{% let flags = 2 %}{! 1 | flags !}{! 1 | (flags) !}{! 1 | other !}{% endif %}');
        $body = $nodes[0] instanceof ConditionalNode ? $nodes[0]->body : [];

        self::assertInstanceOf(EchoNode::class, $body[1]);
        self::assertInstanceOf(FilterOrBitwiseOrNode::class, $body[1]->operand);
        self::assertInstanceOf(IdentifierNode::class, $body[1]->operand->right);
        self::assertSame('flags', $body[1]->operand->right->name);
        self::assertNotNull($body[1]->operand->variable);
        self::assertMangled('flags', 0, $body[1]->operand->variable->name);

        self::assertInstanceOf(EchoNode::class, $body[3]);
        self::assertInstanceOf(FilterOrBitwiseOrNode::class, $body[3]->operand);
        self::assertNull($body[3]->operand->variable);

        self::assertInstanceOf(EchoNode::class, $body[2]);
        self::assertNotContains('flags', $this->identifiers($body[2]->operand));
    }

    public function testDuplicateLetInTheSameScopeThrows(): void
    {
        self::expectException(CompilerException::class);
        self::expectExceptionMessage('Variable "x" is already declared with let in this scope');

        $this->resolve('{% if a %}{% let x = 1 %}{% let x = 2 %}{% endif %}');
    }

    public function testDuplicateTopLevelLetThrows(): void
    {
        self::expectException(CompilerException::class);

        $this->resolve('{% let x = 1 %}{% let x = 2 %}');
    }

    public function testInternalNamesDependOnTheTemplate(): void
    {
        $first = $this->resolve('{% if a %}{% let x = 1 %}{! x !}{% endif %}');
        $second = $this->resolve('{% if b %}{% let x = 1 %}{! x !}{% endif %}');
        $again = $this->resolve('{% if a %}{% let x = 1 %}{! x !}{% endif %}');

        self::assertNotSame($this->identifiers($first), $this->identifiers($second));
        self::assertSame($this->identifiers($first), $this->identifiers($again));
    }

    public function testConcatNodesAreResolved(): void
    {
        $nodes = (new ScopeResolver())->resolve(
            new NodeStream(
                nodes: [
                    new BlockNode(
                        name: 'content',
                        body: [
                            new AssignmentNode(
                                name: new IdentifierNode(
                                    name: 'x',
                                ),
                                value: LiteralNode::createInt(1),
                                operator: AssignmentSymbol::ASSIGN,
                                declaration: true,
                            ),
                            new EchoNode(
                                operand: new ConcatNode(
                                    operands: [
                                        new IdentifierNode(
                                            name: 'x',
                                        ),
                                        LiteralNode::createString('!'),
                                    ],
                                ),
                            ),
                        ],
                    ),
                ],
            ),
        )->nodes;

        self::assertInstanceOf(BlockNode::class, $nodes[0]);
        self::assertInstanceOf(EchoNode::class, $nodes[0]->body[1]);
        self::assertInstanceOf(ConcatNode::class, $nodes[0]->body[1]->operand);
        self::assertMangled('x', 0, $this->identifiers($nodes[0]->body[1]->operand)[0]);
    }
}
