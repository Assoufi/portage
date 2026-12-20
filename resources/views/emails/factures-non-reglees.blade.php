<x-mail::message>

Bonjour{{ $client?->nom ? ' '.$client->nom : '' }},

Nous vous rappelons que la{{ $factures->count() > 1 ? 's' : '' }} facture{{ $factures->count() > 1 ? 's' : '' }} suivante{{ $factures->count() > 1 ? 's' : '' }} reste{{ $factures->count() > 1 ? 'nt' : '' }} à régler. Vous trouverez le{{ $factures->count() > 1 ? 's' : '' }} PDF ci-joint{{ $factures->count() > 1 ? 's' : '' }}.

<x-mail::table>
| N° Facture | Date facture | Échéance | Montant TTC |
|:-----------|:-------------|:---------|------------:|
@foreach($factures as $facture)
| **{{ $facture->numero_facture }}** | {{ $facture->date_facture_formatee }} | {{ $facture->date_echeance_formatee }} | {{ $facture->montant_ttc_formate }} |
@endforeach
</x-mail::table>

Nous vous prions de bien vouloir procéder au règlement dans les meilleurs délais.

Cordialement

</x-mail::message>
