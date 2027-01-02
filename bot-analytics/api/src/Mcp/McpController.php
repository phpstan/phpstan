<?php declare(strict_types = 1);

namespace App\Mcp;

use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Server;
use Mcp\Server\Transport\Http\Middleware\PassthroughMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/** Lets agents in Amp ask about the traffic. AmpUserProvider says which ones. */
#[AsController]
final readonly class McpController
{
    public function __construct(
        private TrafficTools $tools,
        private LoggerInterface $logger,
    ) {
    }

    /** Without sessions, because each request may reach another instance of the Lambda function. */
    #[Route('/api/mcp', name: 'mcp', methods: ['POST'], format: 'json')]
    public function __invoke(Request $request): Response
    {
        $readOnly = new ToolAnnotations(readOnlyHint: true, openWorldHint: false);
        $server = Server::builder()
            ->setServerInfo('phpstan.org traffic', '1.0.0')
            ->setInstructions('Who reads phpstan.org, including AI agents and other bots. Start with report. Use query for anything else, such as raw access logs.')
            ->setLogger($this->logger)
            ->addTool($this->tools->report(...), 'report', annotations: $readOnly)
            ->addTool($this->tools->query(...), 'query', annotations: $readOnly)
            ->addTool($this->tools->queryResult(...), 'query_result', annotations: $readOnly)
            ->addTool($this->tools->savedQueries(...), 'saved_queries', annotations: $readOnly)
            ->build();

        $factory = new Psr17Factory();
        $response = $server->run(new StreamableHttpTransport(
            new PsrHttpFactory()->createRequest($request),
            $factory,
            $factory,
            $this->logger,
            // The default ones protect servers without a login from websites open in a browser.
            [new PassthroughMiddleware()],
        ));

        return new HttpFoundationFactory()->createResponse($response);
    }
}
