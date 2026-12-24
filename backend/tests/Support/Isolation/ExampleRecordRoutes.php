<?php

declare(strict_types=1);

namespace Tests\Support\Isolation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Example routes over testing.tenant_records for the probe's self-tests. They
 * never filter by clinic_id: RLS does.
 */
final class ExampleRecordRoutes
{
    public const string PREFIX = 'api/v1/_test/';

    public static function register(): void
    {
        Route::middleware(['api', 'auth'])->group(function (): void {
            Route::get('api/v1/_test/tenant-records/{record}', function (string $record) {
                $row = DB::table('testing.tenant_records')->where('id', $record)->first();
                abort_if($row === null, 404);

                return ['id' => $row->id, 'label' => $row->label];
            });

            Route::delete('api/v1/_test/tenant-records/{record}', function (string $record) {
                abort_if(DB::table('testing.tenant_records')->where('id', $record)->delete() === 0, 404);

                return response()->noContent();
            });
        });
    }
}
