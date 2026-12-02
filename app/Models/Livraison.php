<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Livraison extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'livraisons';

    protected $primaryKey = 'id';

    protected $fillable = [
        'facture_id',
        'numero_bl',
        'date_bl',
        'statut',
    ];

    protected $casts = [
        'date_bl' => 'date:Y-m-d',
        'statut' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected $attributes = [
        'statut' => true,
    ];

    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class, 'facture_id');
    }

    // Accesseurs
    public function getDateBlFormateeAttribute(): string
    {
        return $this->date_bl?->format('d/m/Y') ?? '-';
    }

    public function getStatutLabelAttribute(): string
    {
        return $this->statut ? 'Actif' : 'Inactif';
    }

    public function getStatutBadgeAttribute(): string
    {
        return $this->statut
            ? '<span class="px-2 py-1 text-xs font-semibold text-green-800 bg-green-200 rounded-full">Actif</span>'
            : '<span class="px-2 py-1 text-xs font-semibold text-red-800 bg-red-200 rounded-full">Inactif</span>';
    }

    public function getDeviseAttribute(): string
    {
        return $this->facture?->client?->devise ?? 'MAD';
    }

    /**
     * Nom du fichier PDF : Bon_Livraison_{client}_{numéro}.pdf
     */
    public function nomFichierPdf(): string
    {
        $nom = collect([
            'Bon_Livraison',
            $this->facture?->client?->nom,
            $this->numero_bl,
        ])
            ->map(fn ($partie) => (string) $partie)
            ->map(fn ($partie) => preg_replace('/[\\\\\/:*?"<>|]+/u', '-', $partie))
            ->map(fn ($partie) => preg_replace('/\s+/u', '_', trim($partie)))
            ->map(fn ($partie) => trim($partie, '._-'))
            ->filter(fn ($partie) => $partie !== '')
            ->implode('_');

        return ($nom !== '' ? $nom : 'bon_livraison').'.pdf';
    }

    // Mutateurs
    public function setNumeroBlAttribute($value): void
    {
        $this->attributes['numero_bl'] = $value ? strtoupper(trim($value)) : $value;
    }

    /**
     * Génère le prochain numéro de bon de livraison au format "BL-yyyy-0001".
     * Incrémente le maximum existant (+ soft-deleted, à cause de la contrainte UNIQUE).
     */
    public static function genererNumeroBl(): string
    {
        $prefixe = 'BL-'.date('Y').'-';

        $dernier = static::withTrashed()
            ->where('numero_bl', 'LIKE', $prefixe.'%')
            ->orderBy('id', 'desc')
            ->value('numero_bl');

        $numero = $dernier ? (int) substr($dernier, strlen($prefixe)) + 1 : 1;

        return $prefixe.str_pad((string) $numero, 4, '0', STR_PAD_LEFT);
    }

    // Scopes
    public function scopeActif($query)
    {
        return $query->where('statut', true);
    }

    public function scopeParPeriode($query, $debut, $fin)
    {
        return $query->whereBetween('date_bl', [$debut, $fin]);
    }

    public function scopeParFacture($query, $factureId)
    {
        return $query->where('facture_id', $factureId);
    }

    public function scopeRecherche($query, $terme)
    {
        $terme = trim((string) $terme);

        if ($terme === '') {
            return $query;
        }

        $like = '%'.$terme.'%';

        return $query->where(function ($q) use ($like) {
            $q->where('numero_bl', 'LIKE', $like)
                ->orWhereHas('facture', fn ($f) => $f->where('numero_facture', 'LIKE', $like))
                ->orWhereHas('facture.client', fn ($c) => $c->where('nom', 'LIKE', $like))
                ->orWhereHas('facture.fournisseur', fn ($f) => $f->where('nom', 'LIKE', $like));
        });
    }
}
