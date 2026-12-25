<?php

namespace Narvi\Shop\Tests;

use App\Models\Setting;
use App\RevisionConflict;
use Closure;
use Illuminate\Foundation\Application;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Narvi\Payments\Seller;
use Narvi\Shop\Selling;
use Tests\AtOnce;

require_once __DIR__.'/ShopTestCase.php';

/**
 * Who sells is one setting, which the shop and the other modules that sell write in turn.
 */
class SellerTest extends ShopTestCase
{
    use AtOnce;

    private const array ROSSI = ['name' => 'Rossi srl', 'address' => 'Via Po 1', 'email' => 'shop@example.com', 'phone' => null, 'tax_number' => null, 'register' => null];

    public function test_each_leaves_what_the_other_saved(): void
    {
        $this->assertFalse(Seller::knows());
        Selling::change(RevisionConflict::seen(Selling::current()), ['vat_mode' => 'home', 'return_cost' => 'shop', 'orders_email' => 'orders@example.com']);
        $seller = RevisionConflict::seen(Seller::current());
        $shop = RevisionConflict::seen(Selling::current());

        // The shop changes what only it knows: that is no conflict for the others.
        Selling::change($shop, ['withdrawal_days' => 30]);
        $shop = RevisionConflict::seen(Selling::current());
        Seller::change($seller, ['seller' => self::ROSSI, 'country' => 'IT', 'keep_years' => 5]);
        $this->assertTrue(Seller::knows());
        $all = ['vat_mode' => 'home', 'return_cost' => 'shop', 'orders_email' => 'orders@example.com', 'withdrawal_days' => 30, 'seller' => self::ROSSI, 'country' => 'IT', 'keep_years' => 5];
        $this->assertEquals($all, Arr::only(Selling::current(), array_keys($all)));
        $this->assertArrayNotHasKey('vat_mode', Seller::current());

        foreach ([fn () => Seller::change($seller, ['country' => 'FR']), fn () => Selling::change($shop, ['country' => 'FR'])] as $change) {
            try {
                $change();
                $this->fail('Somebody else had saved.');
            } catch (ValidationException $conflict) {
                $this->assertArrayHasKey('revision', $conflict->errors());
            }
        }

        $this->assertSame('IT', Seller::current()['country']);
    }

    public function test_of_two_forms_at_once_one_is_told(): void
    {
        // Nothing was ever saved, so there is no row yet that could be locked.
        $this->assertNull(Setting::query()->find(Seller::SETTING));
        $answers = $this->atOnce('save', [['shop', RevisionConflict::seen(Selling::current())], ['other', RevisionConflict::seen(Seller::current())]]);
        sort($answers);
        $this->assertSame(['refused', 'saved'], $answers);
        $this->assertContains(Seller::current()['country'], ['IT', 'FR']);
    }

    /**
     * @return Closure(): string
     */
    public static function save(Application $app, string $who, string $seen): Closure
    {
        return function () use ($who, $seen): string {
            try {
                $who === 'shop' ? Selling::change($seen, ['country' => 'IT']) : Seller::change($seen, ['country' => 'FR']);

                return 'saved';
            } catch (ValidationException) {
                return 'refused';
            }
        };
    }
}
