<?php

declare(strict_types=1);

use App\Modules\Events\Presentation\Http\EventsAction;
use App\Modules\Events\Presentation\Http\SpeakerApplicationsAction;
use App\Modules\Identity\Presentation\Http\AuthAction;
use App\Modules\Identity\Presentation\Http\EmailChangeAction;
use App\Modules\Identity\Presentation\Http\PasswordAction;
use App\Modules\Profile\Presentation\Http\AccountAction;
use App\Modules\Profile\Presentation\Http\AvatarAction;
use App\Modules\Site\Presentation\Http\AboutAction;
use App\Modules\Site\Presentation\Http\CatalogsAction;
use App\Modules\Site\Presentation\Http\HomeAction;
use App\Modules\Volunteer\Presentation\Http\ApplicationsAction;
use App\Modules\Volunteer\Presentation\Http\TasksAction;
use App\Web\DocumentationAction;
use App\Web\HealthAction;
use Yiisoft\Router\Group;
use Yiisoft\Router\Route;

return [
    Route::get('/api/docs')->action([DocumentationAction::class, 'index'])->name('documentation.index'),
    Route::get('/api/docs/swagger.js')->action([DocumentationAction::class, 'script'])->name('documentation.script'),
    Route::get('/api/docs/brand.css')->action([DocumentationAction::class, 'stylesheet'])->name('documentation.stylesheet'),
    Route::get('/api/docs/wordmark.svg')->action([DocumentationAction::class, 'wordmark'])->name('documentation.wordmark'),
    Route::get('/api/openapi.json')->action([DocumentationAction::class, 'specification'])->name('documentation.specification'),
    Group::create('/api/v1')
        ->routes(
            Route::get('/health')
                ->action(HealthAction::class)
                ->name('health'),
            Route::get('/home')->action(HomeAction::class)->name('home'),
            Route::get('/about')->action(AboutAction::class)->name('about'),
            Route::get('/catalogs')->action(CatalogsAction::class)->name('catalogs'),
            Route::get('/volunteer/tasks')->action([TasksAction::class, 'index'])->name('volunteer.tasks'),
            Route::get('/volunteer/tasks/{id}')->action([TasksAction::class, 'detail'])->name('volunteer.task'),
            Route::post('/volunteer/tasks/{id}/applications')->action([ApplicationsAction::class, 'submit'])->name('volunteer.apply'),
            Route::get('/speaker/application-targets')->action([SpeakerApplicationsAction::class, 'targets'])->name('speaker.targets'),
            Route::post('/speaker/applications')->action([SpeakerApplicationsAction::class, 'submit'])->name('speaker.apply'),
            Route::get('/auth/csrf')->action([AuthAction::class, 'csrf'])->name('auth.csrf'),
            Route::post('/auth/register')->action([AuthAction::class, 'register'])->name('auth.register'),
            Route::post('/auth/email/resend')->action([AuthAction::class, 'resend'])->name('auth.email.resend'),
            Route::post('/auth/email/correction')->action([AuthAction::class, 'correctEmail'])->name('auth.email.correction'),
            Route::post('/auth/email/verify')->action([AuthAction::class, 'verify'])->name('auth.email.verify'),
            Route::post('/auth/login')->action([AuthAction::class, 'login'])->name('auth.login'),
            Route::post('/auth/logout')->action([AuthAction::class, 'logout'])->name('auth.logout'),
            Route::post('/auth/password/forgot')->action([PasswordAction::class, 'forgot'])->name('auth.password.forgot'),
            Route::post('/auth/password/reset')->action([PasswordAction::class, 'reset'])->name('auth.password.reset'),
            Route::get('/me')->action([AccountAction::class, 'me'])->name('account.me'),
            Route::delete('/me')->action([AuthAction::class, 'deleteAccount'])->name('account.delete'),
            Route::get('/me/access')->action([AccountAction::class, 'access'])->name('account.access'),
            Route::post('/me/email-change')->action([EmailChangeAction::class, 'request'])->name('account.email-change.request'),
            Route::post('/me/email-change/confirm')->action([EmailChangeAction::class, 'confirm'])->name('account.email-change.confirm'),
            Route::post('/me/password/change-request')->action([PasswordAction::class, 'changeRequest'])->name('account.password.request'),
            Route::get('/me/applications')->action([ApplicationsAction::class, 'index'])->name('account.applications'),
            Route::post('/me/applications/{id}/withdraw')->action([ApplicationsAction::class, 'withdraw'])->name('account.applications.withdraw'),
            Route::patch('/me/profile')->action([AccountAction::class, 'update'])->name('account.profile.update'),
            Route::post('/me/avatar')->action([AvatarAction::class, 'upload'])->name('account.avatar.upload'),
            Route::get('/me/avatar/{id}')->action([AvatarAction::class, 'image'])->name('account.avatar.image'),
            Route::get('/events')->action([EventsAction::class, 'index'])->name('events.index'),
            Route::get('/events/calendar')->action([EventsAction::class, 'calendar'])->name('events.calendar'),
            Route::get('/events/{slug}')->action([EventsAction::class, 'detail'])->name('events.detail'),
        ),
];
