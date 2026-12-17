<?php

declare(strict_types=1);

return [
    'applications:pending' => \App\Modules\Applications\Presentation\Console\PendingCommand::class,
    'applications:decide' => \App\Modules\Applications\Presentation\Console\DecideCommand::class,
    'applications:assign-event' => \App\Modules\Applications\Presentation\Console\AssignEventCommand::class,
    'applications:send-decision-mail' => \App\Modules\Applications\Presentation\Console\SendDecisionMailCommand::class,
    'events:migrate' => \App\Modules\Events\Presentation\Console\MigrateCommand::class,
    'events:home-hero' => \App\Modules\Events\Presentation\Console\HomeHeroCommand::class,
    'events:publication' => \App\Modules\Events\Presentation\Console\PublicationCommand::class,
    'volunteer:migrate' => \App\Modules\Volunteer\Presentation\Console\MigrateCommand::class,
    'identity:set-access' => \App\Modules\Identity\Presentation\Console\AccessCommand::class,
    'identity:grant-community-role' => \App\Modules\Identity\Presentation\Console\CommunityRoleCommand::class,
    'profile:migrate' => \App\Modules\Profile\Presentation\Console\MigrateCommand::class,
    'profile:prune-avatars' => \App\Modules\Profile\Presentation\Console\PruneAvatarsCommand::class,
    'identity:migrate' => \App\Modules\Identity\Presentation\Console\MigrateCommand::class,
    'identity:seed-test-accounts' => \App\Modules\Identity\Presentation\Console\SeedTestAccountsCommand::class,
    'identity:send-verification-mail' => \App\Modules\Identity\Presentation\Console\SendVerificationMailCommand::class,
    'identity:send-password-reset-mail' => \App\Modules\Identity\Presentation\Console\SendPasswordResetMailCommand::class,
    'identity:send-email-change-mail' => \App\Modules\Identity\Presentation\Console\SendEmailChangeMailCommand::class,
];
