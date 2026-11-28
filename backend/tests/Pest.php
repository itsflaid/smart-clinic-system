<?php

declare(strict_types=1);

use Tests\TestCase;

/*
| Feature test memakai TestCase Laravel. Saat tes pertama yang menyentuh DB
| dibuat (T-012), tambahkan ->use(RefreshDatabase::class). Database tes: MySQL
| `clinic_testing` (lihat phpunit.xml).
*/
pest()->extend(TestCase::class)->in('Feature');
