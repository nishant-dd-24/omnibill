<?php

arch('controllers do not depend on infrastructure')
    ->expect('Modules\*\Http\Controllers')
    ->not->toUse('Modules\*\Infrastructure');

arch('domain does not depend on infrastructure or http')
    ->expect('Modules\*\Domain')
    ->not->toUse(['Modules\*\Infrastructure', 'Modules\*\Http']);
