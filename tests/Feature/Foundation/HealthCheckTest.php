<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

it('reports up when dependencies are healthy', function (): void {
    $this->get('/up')->assertOk();
});

it('reports down when the database check fails', function (): void {
    config(['app.debug' => false]);

    DB::partialMock()->shouldReceive('select')->once()->andThrow(new RuntimeException('Database is down.'));

    $this->get('/up')->assertServerError();
});
