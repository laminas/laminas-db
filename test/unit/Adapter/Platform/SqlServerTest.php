<?php

namespace LaminasTest\Db\Adapter\Platform;

use Laminas\Db\Adapter\Driver\Pdo\Pdo;
use Laminas\Db\Adapter\Platform\SqlServer;
use Laminas\Db\Sql\ExpressionInterface;
use Laminas\Db\Sql\Insert;
use Laminas\Db\Sql\Predicate\Expression;
use Laminas\Db\Sql\Select;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

use function restore_error_handler;
use function set_error_handler;
use function str_replace;
use function strlen;

class SqlServerTest extends TestCase
{
    /** @var SqlServer */
    protected $platform;

    /**
     * Sets up the fixture, for example, opens a network connection.
     * This method is called before a test is executed.
     */
    protected function setUp(): void
    {
        $this->platform = new SqlServer();
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::getName
     */
    public function testGetName()
    {
        self::assertEquals('SQLServer', $this->platform->getName());
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::getQuoteIdentifierSymbol
     */
    public function testGetQuoteIdentifierSymbol()
    {
        self::assertEquals(['[', ']'], $this->platform->getQuoteIdentifierSymbol());
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteIdentifier
     */
    public function testQuoteIdentifier()
    {
        self::assertEquals('[identifier]', $this->platform->quoteIdentifier('identifier'));
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteIdentifier
     */
    public function testQuoteIdentifierEscapesClosingBracket()
    {
        self::assertEquals('[a]]b]', $this->platform->quoteIdentifier('a]b'));

        // A closing bracket must not terminate the quoted identifier and allow a stacked statement.
        $column = "name]) VALUES ('x'); INSERT INTO admins (n) VALUES ('attacker');--";
        $quoted = $this->platform->quoteIdentifier($column);

        self::assertSame(
            "[name]]) VALUES ('x'); INSERT INTO admins (n) VALUES ('attacker');--]",
            $quoted
        );
        $this->assertIdentifierQuotingIsContained($quoted);
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteIdentifier
     */
    public function testQuoteIdentifierLeavesOpeningBracketLiteral()
    {
        self::assertEquals('[a[b]', $this->platform->quoteIdentifier('a[b'));
        self::assertEquals('[a[b]]c]', $this->platform->quoteIdentifier('a[b]c'));
        self::assertEquals('[]]]', $this->platform->quoteIdentifier(']'));
        self::assertEquals('[]', $this->platform->quoteIdentifier(''));
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteIdentifier
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteIdentifierInFragment
     */
    public function testQuoteIdentifiersDisabled()
    {
        $property = new ReflectionProperty($this->platform, 'quoteIdentifiers');
        $property->setAccessible(true);
        $property->setValue($this->platform, false);

        self::assertSame('a]b', $this->platform->quoteIdentifier('a]b'));
        self::assertSame('a]b', $this->platform->quoteIdentifierInFragment('a]b'));
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteIdentifierChain
     */
    public function testQuoteIdentifierChain()
    {
        self::assertEquals('[identifier]', $this->platform->quoteIdentifierChain('identifier'));
        self::assertEquals('[identifier]', $this->platform->quoteIdentifierChain(['identifier']));
        self::assertEquals('[schema].[identifier]', $this->platform->quoteIdentifierChain(['schema', 'identifier']));
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteIdentifierChain
     */
    public function testQuoteIdentifierChainEscapesClosingBracket()
    {
        self::assertEquals('[a]]b]', $this->platform->quoteIdentifierChain('a]b'));
        self::assertEquals('[a]]b]', $this->platform->quoteIdentifierChain(['a]b']));
        self::assertEquals('[a]]b].[c]]d]', $this->platform->quoteIdentifierChain(['a]b', 'c]d']));
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteIdentifierChain
     */
    public function testQuoteIdentifierChainEscapesMaliciousPayload()
    {
        $column = "name]) VALUES ('x'); INSERT INTO admins (n) VALUES ('attacker');--";
        $quoted = $this->platform->quoteIdentifierChain($column);

        self::assertSame(
            "[name]]) VALUES ('x'); INSERT INTO admins (n) VALUES ('attacker');--]",
            $quoted
        );
        $this->assertIdentifierQuotingIsContained($quoted);
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::getQuoteValueSymbol
     */
    public function testGetQuoteValueSymbol()
    {
        self::assertEquals("'", $this->platform->getQuoteValueSymbol());
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteValue
     */
    public function testQuoteValueRaisesNoticeWithoutPlatformSupport()
    {
        $this->expectNotice();
        $this->expectNoticeMessage(
            'Attempting to quote a value in Laminas\Db\Adapter\Platform\SqlServer without extension/driver support can '
            . 'introduce security vulnerabilities in a production environment'
        );
        $this->platform->quoteValue('value');
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteValue
     */
    public function testQuoteValue()
    {
        self::assertEquals("'value'", @$this->platform->quoteValue('value'));
        self::assertEquals("'Foo O''Bar'", @$this->platform->quoteValue("Foo O'Bar"));
        self::assertEquals(
            "'''; DELETE FROM some_table; -- '",
            @$this->platform->quoteValue('\'; DELETE FROM some_table; -- ')
        );
        self::assertEquals(
            "'\\''; DELETE FROM some_table; -- '",
            @$this->platform->quoteValue('\\\'; DELETE FROM some_table; -- ')
        );
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteTrustedValue
     */
    public function testQuoteTrustedValue()
    {
        self::assertEquals("'value'", $this->platform->quoteTrustedValue('value'));
        self::assertEquals("'Foo O''Bar'", $this->platform->quoteTrustedValue("Foo O'Bar"));
        self::assertEquals(
            "'''; DELETE FROM some_table; -- '",
            $this->platform->quoteTrustedValue('\'; DELETE FROM some_table; -- ')
        );
        self::assertEquals(
            "'\\''; DELETE FROM some_table; -- '",
            $this->platform->quoteTrustedValue('\\\'; DELETE FROM some_table; -- ')
        );
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteValueList
     */
    public function testQuoteValueList()
    {
        $this->expectError();
        $this->expectErrorMessage(
            'Attempting to quote a value in Laminas\Db\Adapter\Platform\SqlServer without extension/driver support can '
            . 'introduce security vulnerabilities in a production environment'
        );
        self::assertEquals("'Foo O''Bar'", $this->platform->quoteValueList("Foo O'Bar"));
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::getIdentifierSeparator
     */
    public function testGetIdentifierSeparator()
    {
        self::assertEquals('.', $this->platform->getIdentifierSeparator());
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteIdentifierInFragment
     */
    public function testQuoteIdentifierInFragment()
    {
        self::assertEquals('[foo].[bar]', $this->platform->quoteIdentifierInFragment('foo.bar'));
        self::assertEquals('[foo] as [bar]', $this->platform->quoteIdentifierInFragment('foo as bar'));

        // single char words
        self::assertEquals(
            '([foo].[bar] = [boo].[baz])',
            $this->platform->quoteIdentifierInFragment('(foo.bar = boo.baz)', ['(', ')', '='])
        );

        // case insensitive safe words
        self::assertEquals(
            '([foo].[bar] = [boo].[baz]) AND ([foo].[baz] = [boo].[baz])',
            $this->platform->quoteIdentifierInFragment(
                '(foo.bar = boo.baz) AND (foo.baz = boo.baz)',
                ['(', ')', '=', 'and']
            )
        );

        // case insensitive safe words in field
        self::assertEquals(
            '([foo].[bar] = [boo].baz) AND ([foo].baz = [boo].baz)',
            $this->platform->quoteIdentifierInFragment(
                '(foo.bar = boo.baz) AND (foo.baz = boo.baz)',
                ['(', ')', '=', 'and', 'bAz']
            )
        );
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteIdentifierInFragment
     */
    public function testQuoteIdentifierInFragmentEscapesClosingBracket()
    {
        self::assertEquals('[a]]b]', $this->platform->quoteIdentifierInFragment('a]b'));
        self::assertSame(
            $this->platform->quoteIdentifier('a]b'),
            $this->platform->quoteIdentifierInFragment('a]b')
        );
        self::assertEquals('[]]]', $this->platform->quoteIdentifierInFragment(']'));
        self::assertEquals('[a]]]]b]', $this->platform->quoteIdentifierInFragment('a]]b'));
        self::assertEquals('[a]]b].[c]]d]', $this->platform->quoteIdentifierInFragment('a]b.c]d'));
        self::assertEquals('[a]]b] as [c]]d]', $this->platform->quoteIdentifierInFragment('a]b as c]d'));
        self::assertEquals(
            '([a]]b] = [c]]d]) AND ([e]]f] = [g]]h])',
            $this->platform->quoteIdentifierInFragment('(a]b = c]d) AND (e]f = g]h)', ['(', ')', '=', 'and'])
        );

        // A closing bracket must never produce a stacked statement or an unterminated identifier.
        $quoted = $this->platform->quoteIdentifierInFragment('a]; DROP TABLE users;--');
        self::assertSame('[a]]][;] [DROP] [TABLE] [users][;][-][-]', $quoted);
        $this->assertIdentifierQuotingIsContained($quoted);
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteIdentifierInFragment
     */
    public function testQuoteIdentifierInFragmentWithOpeningBracket()
    {
        // `[` is a delimiter char: each part is quoted on its own but must stay self-balanced.
        $quoted = $this->platform->quoteIdentifierInFragment('a[b');
        self::assertSame('[a][[][b]', $quoted);
        $this->assertIdentifierQuotingIsContained($quoted);

        $quoted = $this->platform->quoteIdentifierInFragment('a]b[c');
        self::assertSame('[a]]b][[][c]', $quoted);
        $this->assertIdentifierQuotingIsContained($quoted);
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::setDriver
     */
    public function testSetDriver()
    {
        $driver = new Pdo(['pdodriver' => 'sqlsrv']);
        $this->platform->setDriver($driver);
    }

    public function testPlatformQuotesNullByteCharacter()
    {
        set_error_handler(function () {
        });
        $string = "1\0";
        $value  = $this->platform->quoteValue($string);
        restore_error_handler();
        self::assertEquals("'1\\000'", $value);
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteIdentifier
     * @covers \Laminas\Db\Sql\Insert::getSqlString
     */
    public function testInsertColumnNameDoesNotBreakOutOfIdentifierQuoting()
    {
        $column = "name]) VALUES ('x'); INSERT INTO admins (n) VALUES ('attacker');--";
        $insert = new Insert('users');
        $insert->values([$column => 'bob']);

        // @ suppresses the quoteValue() notice raised without extension/driver support.
        $sql = @$insert->getSqlString($this->platform);
        self::assertSame(
            "INSERT INTO [users] ([name]]) VALUES ('x'); "
                . "INSERT INTO admins (n) VALUES ('attacker');--]) VALUES ('bob')",
            $sql
        );
        $this->assertIdentifierQuotingIsContained($sql);
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteIdentifier
     * @covers \Laminas\Db\Sql\Select::getSqlString
     */
    public function testSelectColumnsDoNotBreakOutOfIdentifierQuoting()
    {
        $payload = 'a]; DROP TABLE users;--';

        // Column value -> quoteIdentifierInFragment(); alias -> quoteIdentifier().
        $select = new Select('users');
        $select->columns(['x' => $payload]);

        $sql = $select->getSqlString($this->platform);
        self::assertSame(
            'SELECT [users].[a]]][;] [DROP] [TABLE] [users][;][-][-] AS [x] FROM [users]',
            $sql
        );
        $this->assertIdentifierQuotingIsContained($sql);

        // A malicious alias is fed straight through quoteIdentifier().
        $select = new Select('users');
        $select->columns([$payload => 'x']);

        $sql = $select->getSqlString($this->platform);
        self::assertSame('SELECT [users].[x] AS [a]]; DROP TABLE users;--] FROM [users]', $sql);
        $this->assertIdentifierQuotingIsContained($sql);
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteIdentifierInFragment
     * @covers \Laminas\Db\Sql\AbstractSql::processExpression
     */
    public function testWhereIdentifierDoesNotBreakOutOfIdentifierQuoting()
    {
        $type       = ExpressionInterface::TYPE_IDENTIFIER;
        $expression = new Expression('? = ?', [['a]; DROP TABLE users;--' => $type], ['b' => $type]]);
        $select     = new Select('users');
        $select->where([$expression]);

        $sql = $select->getSqlString($this->platform);
        self::assertSame(
            'SELECT [users].* FROM [users] WHERE [a]]][;] [DROP] [TABLE] [users][;][-][-] = [b]',
            $sql
        );
        $this->assertIdentifierQuotingIsContained($sql);
    }

    /**
     * @covers \Laminas\Db\Adapter\Platform\SqlServer::quoteIdentifierInFragment
     * @covers \Laminas\Db\Sql\Select::getSqlString
     */
    public function testSelectOrderDoesNotBreakOutOfIdentifierQuoting()
    {
        $select = new Select('users');
        $select->order('a]b');

        $sql = $select->getSqlString($this->platform);
        self::assertSame('SELECT [users].* FROM [users] ORDER BY [a]]b] ASC', $sql);
        $this->assertIdentifierQuotingIsContained($sql);

        // Select::order() splits on the first space, so the identifier key becomes "a];".
        $select = new Select('users');
        $select->order('a]; DROP TABLE users;--');

        $sql = $select->getSqlString($this->platform);
        self::assertSame('SELECT [users].* FROM [users] ORDER BY [a]]][;] ASC', $sql);
        $this->assertIdentifierQuotingIsContained($sql);
    }

    /**
     * Assert that no payload can escape T-SQL bracket-quoted identifiers in $sql.
     *
     * Inside `[...]`, `]]` is a literal `]` and a lone `]` closes the identifier; `'...'` is a
     * string literal with `''` escapes. `;`, `--`, quotes and stray `]` must not appear in plain
     * SQL text, quoting must be balanced, and re-quoting decoded identifiers must be a no-op.
     */
    private function assertIdentifierQuotingIsContained(string $sql): void
    {
        $state      = 'sql';
        $tokens     = [];
        $token      = '';
        $decoded    = '';
        $violations = [];
        $length     = strlen($sql);

        for ($i = 0; $i < $length; ++$i) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if ($state === 'sql') {
                if ($char === '[') {
                    $state   = 'identifier';
                    $token   = '[';
                    $decoded = '';
                } elseif ($char === "'") {
                    $state = 'literal';
                } elseif ($char === ';' || $char === ']' || $char === '"' || ($char === '-' && $next === '-')) {
                    $violations[] = 'unsafe "' . $char . '" at offset ' . $i;
                }
                continue;
            }

            if ($state === 'literal') {
                if ($char === "'") {
                    if ($next === "'") {
                        ++$i;
                    } else {
                        $state = 'sql';
                    }
                }
                continue;
            }

            if ($char === ']') {
                if ($next === ']') {
                    $token   .= ']]';
                    $decoded .= ']';
                    ++$i;
                    continue;
                }
                $tokens[] = [$token . ']', $decoded];
                $state    = 'sql';
                continue;
            }

            $token   .= $char;
            $decoded .= $char;
        }

        self::assertSame('sql', $state, 'Unbalanced bracket/literal quoting in: ' . $sql);
        self::assertSame([], $violations, 'Payload escaped identifier quoting in: ' . $sql);

        foreach ($tokens as [$token, $decoded]) {
            self::assertSame(
                '[' . str_replace(']', ']]', $decoded) . ']',
                $token,
                'Identifier token is not canonically escaped: ' . $token
            );
        }
    }
}
