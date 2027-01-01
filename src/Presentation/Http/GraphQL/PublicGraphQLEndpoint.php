<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** POST /graphql/public: the public subgraph. The gateway of the public API calls it for anybody, so there is no login. */
final readonly class PublicGraphQLEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Public GraphQL endpoint')
            ->pipe(Route::post('/graphql/public'))
            ->pipe(ReadGraphQLRequest::class)
            ->pipe(ExecutePublic::class)
            ->pipeError(AnswerNoGraphQLRequest::class);
    }
}
