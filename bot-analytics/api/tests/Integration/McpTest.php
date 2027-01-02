<?php declare(strict_types = 1);

namespace App\Tests\Integration;

use App\Tests\FakeHttpClient;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversNothing]
final class McpTest extends ApiTestCase
{
    /** 2027-01-02 11:42:10 UTC, as in ApiTestCase */
    private const int NOW = 1798890130;

    private const array CLAIMS = [
        'iss' => 'https://ampcode.com/api/workload-identity',
        'aud' => 'https://analytics.example.com',
        'sub' => 'project:test-project:user:test-user:thread:T-1',
        'iat' => self::NOW,
        'exp' => self::NOW + 300,
        'project_id' => 'test-project',
        'user_id' => 'test-user',
        'token_use' => 'mcp',
        'thread_visibility' => 'private',
        'thread_non_owner_can_influence' => false,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        FakeHttpClient::$athena = [
            'StartQueryExecution' => ['QueryExecutionId' => 'query-1'],
            'GetQueryExecution' => ['QueryExecution' => ['Status' => ['State' => 'SUCCEEDED']]],
            'GetQueryResults' => ['ResultSet' => [
                'Rows' => [
                    ['Data' => [['VarCharValue' => 'c_ip'], ['VarCharValue' => 'requests']]],
                    ['Data' => [['VarCharValue' => '192.0.2.1'], []]],
                ],
                'ResultSetMetadata' => ['ColumnInfo' => [['Name' => 'c_ip', 'Type' => 'varchar'], ['Name' => 'requests', 'Type' => 'bigint']]],
            ]],
        ];
    }

    /** Each step may run in another instance of the function, so none of them can need a session. */
    public function testServesAClientWithoutASession(): void
    {
        $initialized = $this->send('initialize', ['protocolVersion' => '2025-11-25', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']]);

        self::assertResponseIsSuccessful();
        self::assertResponseNotHasHeader('Mcp-Session-Id');
        self::assertStringContainsString('"protocolVersion":"2025-11-25"', $initialized);

        $tools = $this->send('tools/list');
        foreach (['report', 'query', 'query_result', 'saved_queries'] as $name) {
            self::assertStringContainsString('"name":"' . $name . '"', $tools);
        }
        self::assertStringContainsString('ClaudeBot', $tools);
    }

    public function testReturnsTheReportOfTheDashboard(): void
    {
        $report = $this->call('report', ['from' => '2027-01-02', 'to' => '2027-01-02', 'bot' => 'Claude-User']);

        self::assertStringContainsString('"structuredContent":{"period":{"start":"2027-01-02T00:00:00+00:00","end":"2027-01-02T11:00:00+00:00"', $report);
        self::assertMatchesRegularExpression('~"structuredContent":.+"bots":\[\{"bot":"Claude-User",[^}]+\}\],~', $report);
        self::assertStringContainsString('"isError":false', $report);
    }

    public function testExplainsAWrongPeriod(): void
    {
        $report = $this->call('report', ['from' => '2027-01-02', 'to' => '2027-01-01']);

        self::assertStringContainsString('The first day must not be after the last one.', $report);
        self::assertStringContainsString('"isError":true', $report);
    }

    public function testReturnsTheRowsOfAQuery(): void
    {
        self::assertStringContainsString(
            '"structuredContent":{"id":"query-1","isFinished":true,"columns":["c_ip","requests"],"rows":[["[IP address]",null]],"hasMoreRows":false}',
            $this->call('query', ['sql' => 'SELECT c_ip, NULL AS requests']),
        );
    }

    public function testASlowQueryCanBeReadLater(): void
    {
        $finished = FakeHttpClient::$athena['GetQueryExecution'];
        FakeHttpClient::$athena['GetQueryExecution'] = ['QueryExecution' => ['Status' => ['State' => 'RUNNING']]];

        self::assertStringContainsString('"structuredContent":{"id":"query-1","isFinished":false,', $this->call('query', ['sql' => 'SELECT 1']));

        FakeHttpClient::$athena['GetQueryExecution'] = $finished;

        self::assertStringContainsString('"isFinished":true,"columns":["c_ip","requests"]', $this->call('query_result', ['id' => 'query-1']));
    }

    public function testSaysWhyAQueryFailed(): void
    {
        FakeHttpClient::$athena['GetQueryExecution'] = ['QueryExecution' => ['Status' => ['State' => 'FAILED', 'StateChangeReason' => 'COLUMN_NOT_FOUND: nope']]];
        $failed = $this->call('query', ['sql' => 'SELECT nope']);

        self::assertStringContainsString('COLUMN_NOT_FOUND: nope', $failed);
        self::assertStringContainsString('"isError":true', $failed);

        FakeHttpClient::$athena['StartQueryExecution'] = ['__type' => 'InvalidRequestException', 'Message' => 'Only one sql statement is allowed.'];

        self::assertStringContainsString('Only one sql statement is allowed.', $this->call('query', ['sql' => 'SELECT 1; SELECT 2']));
    }

    public function testReturnsSavedQueries(): void
    {
        FakeHttpClient::$athena['ListNamedQueries'] = ['NamedQueryIds' => ['a']];
        FakeHttpClient::$athena['GetNamedQuery'] = ['NamedQuery' => ['Name' => 'Audiences by day', 'Database' => 'phpstan_org', 'QueryString' => 'SELECT 1']];

        self::assertStringContainsString('"structuredContent":{"queries":[{"name":"Audiences by day","description":"","sql":"SELECT 1"}]}', $this->call('saved_queries', []));
    }

    /** @param array<string, mixed> $claims */
    #[DataProvider('refusedTokens')]
    public function testRefusesOtherTokens(array $claims, ?OpenSSLAsymmetricKey $key = null): void
    {
        $this->send('tools/list', token: FakeHttpClient::token($claims + self::CLAIMS, $key));

        self::assertResponseStatusCodeSame(401);
    }

    /** @return iterable<string, array{array<string, mixed>, 1?: OpenSSLAsymmetricKey}> */
    public static function refusedTokens(): iterable
    {
        yield 'signed by someone else' => [[], FakeHttpClient::newKey()];
        yield 'for another service' => [['aud' => 'https://other.example.com']];
        yield 'from another issuer' => [['iss' => 'https://example.com']];
        yield 'expired' => [['exp' => self::NOW - 1]];
        yield 'of another user' => [['user_id' => 'other']];
    }

    public function testNeedsAToken(): void
    {
        $this->signIn();
        $this->send('tools/list', token: null);

        self::assertResponseStatusCodeSame(401);
    }

    /** The token is only for agents, which must not sign in to the dashboard with it. */
    public function testTheTokenDoesNotOpenTheDashboard(): void
    {
        $this->client->request('GET', '/api/report?from=2027-01-01&to=2027-01-02', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . FakeHttpClient::token(self::CLAIMS)]);

        self::assertResponseStatusCodeSame(401);
    }

    /** @param array<string, mixed> $arguments */
    private function call(string $tool, array $arguments): string
    {
        return $this->send('tools/call', ['name' => $tool, 'arguments' => (object) $arguments]);
    }

    /** @param array<string, mixed> $params */
    private function send(string $method, array $params = [], ?string $token = ''): string
    {
        $this->client->request('POST', '/api/mcp', server: [
            'HTTP_ACCEPT' => 'application/json, text/event-stream',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_MCP_PROTOCOL_VERSION' => '2025-11-25',
        ] + ($token === null ? [] : ['HTTP_AUTHORIZATION' => 'Bearer ' . ($token === '' ? FakeHttpClient::token(self::CLAIMS) : $token)]), content: (string) json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => $method,
            'params' => (object) $params,
        ]));

        return (string) $this->client->getResponse()->getContent();
    }
}
