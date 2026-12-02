<?php

namespace Tests\Unit;

use App\Models\Facture;
use App\Models\Livraison;
use Carbon\Carbon;
use Tests\TestCase;

class LivraisonModelTest extends TestCase
{
    public function test_fillable_attributes_are_protected(): void
    {
        $livraison = new Livraison;

        foreach (['facture_id', 'numero_bl', 'date_bl', 'statut'] as $attribut) {
            $this->assertTrue($livraison->isFillable($attribut), "L'attribut {$attribut} devrait être fillable.");
        }

        $this->assertFalse($livraison->isFillable('id'), 'L\'identifiant ne devrait pas être fillable.');
    }

    public function test_date_and_statut_attributes_are_cast(): void
    {
        $livraison = new Livraison([
            'date_bl' => '2026-12-02',
            'statut' => 0,
        ]);

        $this->assertInstanceOf(Carbon::class, $livraison->date_bl);
        $this->assertSame('2026-12-02', $livraison->date_bl->format('Y-m-d'));
        $this->assertFalse($livraison->statut);
    }

    public function test_statut_defaults_to_true(): void
    {
        $this->assertTrue((new Livraison)->statut);
    }

    public function test_numero_is_normalized_to_uppercase(): void
    {
        $livraison = new Livraison(['numero_bl' => '  bl-2026-0001  ']);

        $this->assertSame('BL-2026-0001', $livraison->numero_bl);
    }

    public function test_facture_relationship_is_defined(): void
    {
        $livraison = new Livraison;

        $this->assertTrue(method_exists($livraison, 'facture'));
        $this->assertSame(Facture::class, $livraison->facture()->getRelated()::class);
    }
}
