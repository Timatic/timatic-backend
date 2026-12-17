<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar;

use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\PaginationPlugin\Contracts\HasPagination;
use Saloon\PaginationPlugin\CursorPaginator;

class MeetConnector extends Connector implements HasPagination
{
    public function resolveBaseUrl(): string
    {
        return 'https://meet.googleapis.com/v2';
    }

    public function paginate(Request $request): CursorPaginator
    {
        return new class(connector: $this, request: $request) extends CursorPaginator
        {
            protected function applyPagination(Request $request): Request
            {
                $request->query()->add('pageSize', 100);

                if ($this->currentResponse instanceof Response) {
                    $request->query()->add('pageToken', $this->getNextCursor($this->currentResponse));
                }

                return $request;
            }

            protected function getNextCursor(Response $response): string
            {
                return (string) $response->json('nextPageToken');
            }

            protected function isLastPage(Response $response): bool
            {
                return blank($response->json('nextPageToken'));
            }

            protected function getPageItems(Response $response, Request $request): array
            {
                return $response->dto()->all();
            }
        };
    }
}
