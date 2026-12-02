<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class Facture extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'factures';

    protected $primaryKey = 'id';

    protected $fillable = [
        'fournisseur_id',
        'client_id',
        'consultant_id',
        'mission_id',
        'numero_facture',
        'numero_bcm',
        'date_facture',
        'total_ht',
        'taux_tva',
        'montant_ttc',
        'date_paiement',
        'mode_paiement',
        'reference_paiement',
        'date_echeance',
        'remarques',
        'date_reception',
        'date_reglement',
        'mode_reglement',
        'reference_reglement',
        'beneficiaire',
        'statut',
        'periode',
    ];

    protected $casts = [
        'date_facture' => 'date:Y-m-d',
        'date_paiement' => 'date:Y-m-d',
        'date_echeance' => 'date:Y-m-d',
        'date_reception' => 'date:Y-m-d',
        'date_reglement' => 'date:Y-m-d',
        'periode' => 'date:Y-m-d',
        'montant_ttc' => 'float',
        'total_ht' => 'float',
        'taux_tva' => 'float',
        'statut' => 'boolean',
    ];

    protected $attributes = [
        'statut' => true,
        'taux_tva' => 20.00,
    ];

    /**
     * Toute écriture sur une facture invalide les statistiques mises en cache
     * (page index). Les mises à jour de masse via Query Builder ne déclenchent
     * pas ces événements : le TTL court du cache sert alors de filet de sécurité.
     */
    protected static function booted(): void
    {
        $flushStats = static fn () => Cache::forget('factures.stats');

        static::saved($flushStats);
        static::deleted($flushStats);
        static::restored($flushStats);
    }

    public function details(): HasMany
    {
        return $this->hasMany(DetailFacture::class, 'facture_id');
    }

    public function avoirs(): HasMany
    {
        return $this->hasMany(Avoir::class, 'facture_id');
    }

    public function livraisons(): HasMany
    {
        return $this->hasMany(Livraison::class, 'facture_id');
    }

    public function getMontantAvoirsAttribute(): float
    {
        return (float) ($this->avoirs_sum_montant_ttc ?? $this->avoirs()->sum('montant_ttc'));
    }

    public function getMontantRestantAttribute(): float
    {
        return max(0, (float) ($this->montant_ttc ?? 0) - $this->montant_avoirs);
    }

    public function getEstAnnuleeAttribute(): bool
    {
        return $this->montant_restant <= 0.009 && $this->montant_avoirs > 0;
    }

    public function fournisseur(): BelongsTo
    {
        return $this->belongsTo(Fournisseur::class, 'fournisseur_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class, 'mission_id');
    }

    public function consultant(): BelongsTo
    {
        return $this->belongsTo(Consultant::class, 'consultant_id');
    }

    public function calculateTotals(): void
    {
        $this->loadMissing('details');
        $totalHt = $this->details->sum('montant_ht');
        $tvaRate = $this->client?->tva ?? 20;
        $tva = $totalHt * $tvaRate / 100;
        $montant = $totalHt + $tva;

        $this->total_ht = $totalHt;
        $this->taux_tva = $tvaRate;
        $this->montant_ttc = $montant;
    }

    public function getIsRegleeAttribute(): bool
    {
        return ! is_null($this->date_reglement);
    }

    /**
     * Nom du fichier PDF : Facture_{client}_{fournisseur}_{numéro}.pdf
     */
    public function nomFichierPdf(): string
    {
        $nom = collect([
            'Facture',
            $this->client?->nom,
            $this->fournisseur?->nom,
            $this->numero_facture,
        ])
            ->map(fn ($partie) => (string) $partie)
            ->map(fn ($partie) => preg_replace('/[\\\\\/:*?"<>|]+/u', '-', $partie))
            ->map(fn ($partie) => preg_replace('/\s+/u', '_', trim($partie)))
            ->map(fn ($partie) => trim($partie, '._-'))
            ->filter(fn ($partie) => $partie !== '')
            ->implode('_');

        return ($nom !== '' ? $nom : 'facture').'.pdf';
    }

    public function getMontantTtcFormateAttribute(): string
    {
        return number_format($this->montant_ttc ?? 0, 2, ',', ' ');
    }

    public function getTotalHtFormateAttribute(): string
    {
        return number_format($this->total_ht ?? 0, 2, ',', ' ');
    }

    public function getDateFactureFormateeAttribute(): string
    {
        return $this->date_facture?->format('d/m/Y') ?? '-';
    }

    public function getDateEcheanceFormateeAttribute(): string
    {
        return $this->date_echeance?->format('d/m/Y') ?? '-';
    }

    public function getDateReglementFormateeAttribute(): string
    {
        return $this->date_reglement?->format('d/m/Y') ?? '-';
    }

    public function getStatutLabelAttribute(): string
    {
        return $this->statut ? 'Active' : 'Inactive';
    }

    public function getStatutBadgeAttribute(): string
    {
        if ($this->is_reglee) {
            return '<span class="px-2 py-1 text-xs font-semibold text-green-800 bg-green-200 rounded-full">Réglée</span>';
        }

        if ($this->date_echeance && $this->date_echeance->isPast()) {
            return '<span class="px-2 py-1 text-xs font-semibold text-red-800 bg-red-200 rounded-full">En retard</span>';
        }

        return $this->statut
            ? '<span class="px-2 py-1 text-xs font-semibold text-blue-800 bg-blue-200 rounded-full">En attente</span>'
            : '<span class="px-2 py-1 text-xs font-semibold text-red-800 bg-red-200 rounded-full">Inactive</span>';
    }

    public function setNumeroFactureAttribute($value): void
    {
        if (! empty($value)) {
            $this->attributes['numero_facture'] = strtoupper(trim($value));
        }
    }

    public function setBeneficiaireAttribute($value): void
    {
        $this->attributes['beneficiaire'] = $value ? ucwords(strtolower(trim($value))) : null;
    }

    public function setRemarquesAttribute($value): void
    {
        $this->attributes['remarques'] = $value ? trim($value) : null;
    }

    public function setMontantTtcAttribute($value): void
    {
        $this->attributes['montant_ttc'] = ($value === '' || $value === null) ? 0 : $value;
    }

    public function setTotalHtAttribute($value): void
    {
        $this->attributes['total_ht'] = ($value === '' || $value === null) ? null : $value;
    }

    public function setTauxTvaAttribute($value): void
    {
        $this->attributes['taux_tva'] = ($value === '' || $value === null) ? 20 : $value;
    }

    public static function genererNumeroFacture(): string
    {
        $prefixe = 'FACT-'.date('Y').'-';
        $dernier = static::withTrashed()
            ->where('numero_facture', 'LIKE', $prefixe.'%')
            ->orderBy('id', 'desc')
            ->value('numero_facture');

        if ($dernier) {
            $numero = (int) substr($dernier, strlen($prefixe)) + 1;
        } else {
            $numero = 1;
        }

        return $prefixe.str_pad($numero, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Génère le prochain numéro au format "yyyy-ddd" pour un fournisseur donné.
     * Incrémente le maximum existant (+ soft-deleted, à cause de la contrainte UNIQUE),
     * ou démarre à "{année courante}-001" si aucune facture n'existe encore.
     */
    public static function genererNumeroFacturePourFournisseur(?int $fournisseurId = null): string
    {
        // Seuls les numéros déjà au format yyyy-ddd sont pris en compte
        $query = static::withTrashed()
            ->where('numero_facture', 'REGEXP', '^[0-9]{4}-[0-9]+$');

        // Le compteur est propre à chaque fournisseur
        if ($fournisseurId !== null) {
            $query->where('fournisseur_id', $fournisseurId);
        }

        // Recherche du maximum (année puis séquence)
        $maxAnnee = null;
        $maxSequence = 0;
        foreach ($query->pluck('numero_facture') as $numero) {
            [$annee, $sequence] = array_map('intval', explode('-', $numero));

            if ($maxAnnee === null || $annee > $maxAnnee
                || ($annee === $maxAnnee && $sequence > $maxSequence)) {
                $maxAnnee = $annee;
                $maxSequence = $sequence;
            }
        }

        $annee = $maxAnnee ?? (int) date('Y');

        return $annee.'-'.str_pad((string) ($maxSequence + 1), 3, '0', STR_PAD_LEFT);
    }

    public function scopeActif($query)
    {
        return $query->where('statut', true);
    }

    public function scopeNonReglee($query)
    {
        return $query->whereNull('date_reglement');
    }

    public function scopeReglee($query)
    {
        return $query->whereNotNull('date_reglement');
    }

    public function scopeParPeriode($query, $debut, $fin)
    {
        return $query->whereBetween('date_facture', [$debut, $fin]);
    }

    public function scopeParEcheance($query, $debut, $fin)
    {
        return $query->whereBetween('date_echeance', [$debut, $fin]);
    }

    public function scopeParFournisseur($query, $fournisseurId)
    {
        return $query->where('fournisseur_id', $fournisseurId);
    }

    public function scopeParClient($query, $clientId)
    {
        return $query->where('client_id', $clientId);
    }

    public function scopeParConsultant($query, $consultantId)
    {
        return $query->where('consultant_id', $consultantId);
    }

    public function scopeRecherche($query, $terme)
    {
        $terme = trim((string) $terme);

        if ($terme === '') {
            return $query;
        }

        $like = '%'.$terme.'%';

        // Toutes les clauses OR doivent être regroupées dans une seule parenthèse,
        // sinon elles "fuient" et annulent les autres filtres (client, période…)
        // ainsi que le scope SoftDeletes.
        return $query->where(function ($q) use ($like) {
            $q->where('numero_facture', 'LIKE', $like)
                ->orWhere('beneficiaire', 'LIKE', $like)
                ->orWhereHas('client', fn ($c) => $c->where('nom', 'LIKE', $like))
                ->orWhereHas('fournisseur', fn ($f) => $f->where('nom', 'LIKE', $like))
                ->orWhereHas('consultant', fn ($c) => $c->where('nom', 'LIKE', $like));
        });
    }
}
