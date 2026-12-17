<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Consultant;
use App\Models\Facture;
use App\Models\Fournisseur;
use App\Models\User;
use App\Support\PdfImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PdfOptimizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_font_subsetting_is_enabled_for_pdf_generation(): void
    {
        $this->assertTrue((bool) config('dompdf.options.enable_font_subsetting'));
        $this->assertTrue((bool) config('dompdf.options.enable_php') === false);
    }

    public function test_invoice_pdf_uses_resized_image_derivatives_and_stays_small(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $fournisseur = Fournisseur::factory()->create([
            'logo' => 'fournisseurs/grand-logo.png',
            'signature' => 'fournisseurs/grande-signature.png',
        ]);
        $client = Client::factory()->create();
        $consultant = Consultant::factory()->create();

        Storage::disk('public')->put('fournisseurs/grand-logo.png', $this->makeNoisyPng(600, 300));
        Storage::disk('public')->put('fournisseurs/grande-signature.png', $this->makeTransparentPng(800, 400));

        $facture = Facture::create([
            'fournisseur_id' => $fournisseur->id,
            'client_id' => $client->id,
            'consultant_id' => $consultant->id,
            'numero_facture' => '2026-9001',
            'date_facture' => '2026-01-15',
            'total_ht' => 1000,
            'montant_ttc' => 1200,
        ]);

        $response = $this->actingAs($user)->get('/factures/'.$facture->id.'/pdf');

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');

        $content = $response->getContent();

        $this->assertStringStartsWith('%PDF', $content);
        $this->assertLessThan(400 * 1024, strlen($content));

        $derivatives = Storage::disk('public')->allFiles('fournisseurs/pdf');
        $this->assertCount(2, $derivatives);

        foreach ($derivatives as $derivative) {
            $dimensions = getimagesize(Storage::disk('public')->path($derivative));
            $this->assertNotFalse($dimensions);
            $this->assertLessThanOrEqual(400, $dimensions[0]);
        }
    }

    public function test_forgetting_an_image_removes_its_pdf_derivatives(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('fournisseurs/logo.png', $this->makeNoisyPng(600, 300));

        $this->assertNotNull(PdfImage::dataUri('fournisseurs/logo.png', 140));
        $this->assertNotEmpty(Storage::disk('public')->allFiles('fournisseurs/pdf'));

        PdfImage::forget('fournisseurs/logo.png');

        $this->assertSame([], Storage::disk('public')->allFiles('fournisseurs/pdf'));
    }

    private function makeNoisyPng(int $width, int $height): string
    {
        mt_srand(1234);
        $image = imagecreatetruecolor($width, $height);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $color = imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
                imagesetpixel($image, $x, $y, $color);
            }
        }

        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    private function makeTransparentPng(int $width, int $height): string
    {
        mt_srand(4321);
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $alpha = ($x + $y) % 2 === 0 ? 0 : 60;
                $color = imagecolorallocatealpha($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255), $alpha);
                imagesetpixel($image, $x, $y, $color);
            }
        }

        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }
}
