<?php

declare(strict_types=1);

use App\Shared\Media\LocalMediaStorage;
use App\Shared\Media\MediaStorage;

return [MediaStorage::class => LocalMediaStorage::class];
