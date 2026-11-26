<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

/**
 * Tests run on SQLite, which accepts names of any length. MySQL (production) stops at 64 characters.
 */
test('every table, column and index name fits within the MySQL limit', function (): void {
    $tooLong = [];

    foreach (Schema::getTables() as $table) {
        $names = [
            $table['name'],
            ...Schema::getColumnListing($table['name']),
            ...array_column(Schema::getIndexes($table['name']), 'name'),
        ];

        foreach ($names as $name) {
            if (strlen($name) > 64) {
                $tooLong[] = $name;
            }
        }
    }

    expect($tooLong)->toBe([]);
});
