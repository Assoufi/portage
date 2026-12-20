<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/**
 * Notification par email des factures non réglées sélectionnées pour un client.
 * Chaque facture est jointe en PDF signé.
 */
class FacturesNonReglees extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  Collection  $factures  Factures d'un même client.
     * @param  array<int, array{nom: string, contenu: string}>  $pdfs
     */
    public function __construct(
        public Collection $factures,
        public array $pdfs,
    ) {}

    public function build(): static
    {
        $client = $this->factures->first()?->client;
        $fournisseur = $this->factures->first()?->fournisseur?->nom ?? 'Facturation';
        $nombre = $this->factures->count();

        $sujet = $nombre > 1
            ? "Rappel : {$nombre} factures non réglées — {$fournisseur}"
            : "Rappel : facture {$this->factures->first()?->numero_facture} non réglée — {$fournisseur}";

        $mailable = $this->from(config('mail.from.address'), $fournisseur)
            ->subject($sujet)
            ->markdown('emails.factures-non-reglees', [
                'client' => $client,
                'factures' => $this->factures,
            ]);

        foreach ($this->pdfs as $pdf) {
            $mailable->attachData($pdf['contenu'], $pdf['nom'], [
                'mime' => 'application/pdf',
            ]);
        }

        return $mailable;
    }
}
