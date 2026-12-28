<?php

use App\Http\Controllers\Admin\AiController;
use App\Http\Controllers\Admin\BlockController;
use App\Http\Controllers\Admin\BlockDataController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\IntegrationController;
use App\Http\Controllers\Admin\MarketplaceController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\PageCheckController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\ProposalController;
use App\Http\Controllers\Admin\SiteController;
use App\Http\Controllers\Admin\UpdateController;
use App\Http\Middleware\LeaveSessionUnchanged;
use App\Http\Middleware\RequirePasswordForUpdate;
use App\Site;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'approved'])->prefix('admin')->name('admin.')->group(function () {
    Route::post('pages/check', PageCheckController::class)->middleware(LeaveSessionUnchanged::class)->name('pages.check');

    Route::whereNumber('page')->group(function () {
        Route::resource('pages', PageController::class)->except('show');
        Route::put('pages/{page}/publication', [PageController::class, 'publish'])->name('pages.publish');
        Route::delete('pages/{page}/publication', [PageController::class, 'unpublish'])->name('pages.unpublish');
        Route::post('pages/{page}/translations', [PageController::class, 'translate'])->name('pages.translate');
        Route::get('pages/{page}/proposal', [ProposalController::class, 'show'])->name('pages.proposal.show');
        Route::get('pages/{page}/proposal/preview', [ProposalController::class, 'preview'])->name('pages.proposal.preview');
        // Up to 18 digits: a longer id does not fit the column.
        Route::where(['proposal' => '[0-9]{1,18}'])->group(function () {
            Route::post('pages/{page}/proposal/{proposal}', [ProposalController::class, 'accept'])->name('pages.proposal.accept');
            Route::delete('pages/{page}/proposal/{proposal}', [ProposalController::class, 'destroy'])->name('pages.proposal.refuse');
        });
        Route::post('pages/{page}/revisions/{restore}', [PageController::class, 'restore'])->where('restore', '[0-9]{1,18}')->name('pages.restore');
    });

    Route::get('pages/links', [PageController::class, 'links'])->middleware(LeaveSessionUnchanged::class)->name('pages.links');
    Route::get('pages/trash', [PageController::class, 'trash'])->name('pages.trash');
    // Not the page itself, which this would read with all of its blocks. Up to 18 digits: a longer id does not fit the column.
    Route::get('pages/{id}/revision', [PageController::class, 'revision'])->where('id', '[0-9]{1,18}')->middleware(LeaveSessionUnchanged::class.':idle')->name('pages.revision');

    // Up to 18 digits: a longer id does not fit the column.
    Route::where(['trashed' => '[0-9]{1,18}'])->group(function () {
        Route::post('pages/trash/{trashed}', [PageController::class, 'recover'])->name('pages.recover');
        // The one thing about pages that nobody can undo.
        Route::delete('pages/trash/{trashed}', [PageController::class, 'purge'])->middleware('can:administer')->name('pages.purge');
    });

    Route::get('media', [MediaController::class, 'index'])->name('media.index');
    Route::get('media/library', [MediaController::class, 'library'])->middleware(LeaveSessionUnchanged::class)->name('media.library');
    Route::post('media', [MediaController::class, 'store'])->name('media.store');
    Route::delete('media', [MediaController::class, 'destroyMany'])->name('media.destroy-many');

    // Up to 18 digits: a longer id does not fit the column.
    Route::where(['media' => '[0-9]{1,18}'])->group(function () {
        Route::get('media/{media}/uses', [MediaController::class, 'uses'])->middleware(LeaveSessionUnchanged::class)->name('media.uses');
        Route::put('media/{media}', [MediaController::class, 'update'])->name('media.update');
        Route::delete('media/{media}', [MediaController::class, 'destroy'])->name('media.destroy');
    });

    Route::get('blocks', [BlockController::class, 'index'])->name('blocks.index');
    Route::post('blocks/data', BlockDataController::class)->middleware(LeaveSessionUnchanged::class)->name('blocks.data');
    Route::get('blocks/package', [BlockController::class, 'downloadAll'])->name('blocks.download-all');
    Route::get('blocks/{namespace}/{name}', [BlockController::class, 'show'])->name('blocks.show');
    Route::get('blocks/{namespace}/{name}/package', [BlockController::class, 'download'])->name('blocks.download');

    Route::middleware('can:administer')->group(function () {
        // It draws what nobody approved yet.
        Route::get('blocks/{namespace}/{name}/example', [BlockController::class, 'example'])->name('blocks.example');
        // Without the password, which only an approval asks for: it takes a block away from visitors.
        Route::delete('blocks/{namespace}/{name}/review/{hash}', [BlockController::class, 'refuseReview'])->name('blocks.refuse');
        // What the browser found in a block with code. It approves nothing.
        Route::put('blocks/{namespace}/{name}/review/{hash}/checks', [BlockController::class, 'check'])->name('blocks.check');
    });

    Route::get('ai', AiController::class)->name('ai');

    Route::middleware('can:administer')->group(function () {
        // One layout for everybody who uses the panel.
        Route::put('dashboard', [DashboardController::class, 'update'])->name('dashboard.update');
        Route::delete('dashboard/{component}', [DashboardController::class, 'close'])->where('component', '[a-z0-9-]+/[a-z0-9-]+')->name('dashboard.close');

        // The header and the footer are shown to every visitor, on every page.
        Route::get('site', [SiteController::class, 'edit'])->name('site.edit');
        Route::put('site', [SiteController::class, 'update'])->name('site.update');
        Route::get('site/revision', [SiteController::class, 'revision'])->middleware(LeaveSessionUnchanged::class.':idle')->name('site.revision');
        Route::get('site/texts', [SiteController::class, 'editTexts'])->name('site.texts.edit');
        Route::put('site/texts', [SiteController::class, 'updateTexts'])->name('site.texts.update');
        Route::whereIn('part', Site::BLOCKS)->group(function () {
            Route::get('site/{part}', [SiteController::class, 'editPart'])->name('site.part.edit');
            Route::put('site/{part}', [SiteController::class, 'updatePart'])->name('site.part.update');
        });
        Route::get('site/templates/{module}/{name}', [SiteController::class, 'editTemplate'])->name('site.template.edit');
        Route::put('site/templates/{module}/{name}', [SiteController::class, 'updateTemplate'])->name('site.template.update');
        Route::post('site/theme', [SiteController::class, 'previewTheme'])->middleware(LeaveSessionUnchanged::class)->name('site.theme');
        Route::post('site/revisions/{restore}', [SiteController::class, 'restore'])->where('restore', '[0-9]{1,18}')->name('site.restore');
        Route::post('site/redirects', [SiteController::class, 'storeRedirect'])->name('site.redirects.store');
        Route::delete('site/redirects/{redirect}', [SiteController::class, 'destroyRedirect'])->where('redirect', '[0-9]{1,18}')->name('site.redirects.destroy');
    });

    Route::middleware('can:administer')->prefix('updates')->name('updates.')->group(function () {
        Route::get('/', [UpdateController::class, 'index'])->name('index');
        // It asks the official source, and waits for the answer.
        Route::post('check', [UpdateController::class, 'check'])->middleware('throttle:6,1')->name('check');
        // The name of a folder, which becomes part of a path.
        Route::get('runs/{run}/log', [UpdateController::class, 'log'])->where('run', '[0-9]{8}-[0-9]{6}-[0-9a-z.-]+')->name('log');

        Route::middleware(RequirePasswordForUpdate::class)->group(function () {
            Route::post('/', [UpdateController::class, 'store'])->middleware('throttle:6,1')->name('store');
            Route::put('automatic', [UpdateController::class, 'automatic'])->name('automatic');
        });
    });

    // A block is shown to every visitor, on every page that uses it.
    Route::middleware(['can:administer', RequirePassword::class])->group(function () {
        // Not under blocks/, where it would be the address of a block.
        Route::get('blocks-unlock/{namespace?}/{name?}', [BlockController::class, 'unlock'])->name('blocks.unlock');
        Route::post('blocks', [BlockController::class, 'store'])->name('blocks.store');
        Route::delete('blocks/{namespace}/{name}', [BlockController::class, 'destroy'])->name('blocks.destroy');
        Route::post('blocks/{namespace}/{name}/review/{hash}', [BlockController::class, 'approve'])->name('blocks.approve');
        // Up to 18 digits: a longer id does not fit the column.
        Route::post('blocks/{namespace}/{name}/versions/{version}', [BlockController::class, 'goBack'])->where('version', '[0-9]{1,18}')->name('blocks.go-back');
    });

    // A module can change what visitors see, who may register and what an agent may do.
    Route::middleware(['can:administer', RequirePassword::class])->group(function () {
        Route::get('marketplace', [MarketplaceController::class, 'index'])->name('marketplace.index');
        Route::put('marketplace/{module}', [MarketplaceController::class, 'update'])->name('marketplace.update');
    });

    // An integration holds a secret, and can send data of visitors to somebody else.
    Route::middleware(['can:administer', RequirePassword::class])->prefix('integrations')->name('integrations.')->group(function () {
        Route::get('/', [IntegrationController::class, 'index'])->name('index');
        Route::put('{module}/{name}', [IntegrationController::class, 'update'])->name('update');
        Route::delete('{module}/{name}', [IntegrationController::class, 'destroy'])->name('destroy');
        Route::delete('{module}/{name}/proposal', [IntegrationController::class, 'refuse'])->name('refuse');
        // It asks another service, and waits for the answer.
        Route::post('{module}/{name}/test', [IntegrationController::class, 'test'])->middleware('throttle:6,1')->name('test');
    });
});
