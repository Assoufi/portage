<?php

// app/Models/Client.php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'clients';

    protected $fillable = [
        'nom',
        'adresse',
        'email',
        'type_identification',
        'num_identification',
        'tva',
        'devise',
        'statut',
        'contact',
        'periodicite',
        'mode_livraison',
        'telephone',
        'notifyto',
        'notifycc',
        'adresse_facturation',
        'delai_paiement',
        'mode_paiement',
        'remarques',
    ];

    protected $casts = [
        'statut' => 'boolean',
        'tva' => 'float',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
        'delai_paiement' => 'integer',
        'mode_livraison' => 'array',
    ];

    protected $attributes = [
        'statut' => true,
        'tva' => 20.00,
        'devise' => 'MAD',
    ];

    // Relations
    public function missions()
    {
        return $this->hasMany(Mission::class);
    }

    public function factures()
    {
        return $this->hasMany(Facture::class);
    }

    // Accesseurs
    public function getNomCompletAttribute(): string
    {
        return $this->nom;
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

    public function getTvaFormattedAttribute(): string
    {
        return number_format($this->tva, 2).' %';
    }

    // Mutateurs
    public function getModeLivraisonAttribute($value)
    {
        $elements = $value;

        if (is_string($elements)) {
            $elements = trim($elements) === '' ? [] : json_decode($elements, true);
        }

        if (is_array($elements)) {
            return collect($elements)
                ->filter(fn ($e) => is_string($e) && trim($e) !== '')
                ->map(fn ($e) => trim($e))
                ->values()
                ->all();
        }

        // Donnée legacy non JSON ('Papier' ou '"Papier"') : tableau à un élément
        return $elements !== null && $elements !== false && trim($elements) !== ''
            ? [trim($elements)]
            : [];
    }

    public function setModeLivraisonAttribute($value)
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : ($value !== '' ? [$value] : []);
        }

        $elements = collect(is_array($value) ? $value : [])
            ->filter(fn ($e) => is_string($e) && trim($e) !== '')
            ->map(fn ($e) => trim($e))
            ->values()
            ->all();

        $this->attributes['mode_livraison'] = $elements === []
            ? null
            : json_encode($elements, JSON_UNESCAPED_UNICODE);
    }

    public function setTvaAttribute($value)
    {
        $this->attributes['tva'] = ($value === '' || $value === null) ? 20 : $value;
    }

    public function setNomAttribute($value)
    {
        $this->attributes['nom'] = ucwords(strtolower(trim($value)));
    }

    public function setEmailAttribute($value)
    {
        $this->attributes['email'] = $value ? strtolower(trim($value)) : null;
    }

    public function setNumIdentificationAttribute($value)
    {
        $this->attributes['num_identification'] = $value !== null && $value !== '' ? strtoupper(trim($value)) : null;
    }

    public function setTelephoneAttribute($value)
    {
        $this->attributes['telephone'] = $value !== null && trim($value) !== '' ? trim($value) : null;
    }

    public function setNotifytoAttribute($value)
    {
        $this->attributes['notifyto'] = $value !== null && trim($value) !== '' ? trim($value) : null;
    }

    public function setNotifyccAttribute($value)
    {
        $this->attributes['notifycc'] = $value !== null && trim($value) !== '' ? trim($value) : null;
    }

    // Scopes
    public function scopeActif($query)
    {
        return $query->where('statut', true);
    }

    public function scopeParDevise($query, $devise)
    {
        return $query->where('devise', $devise);
    }

    public function scopeRecherche($query, $terme)
    {
        $like = '%'.trim((string) $terme).'%';

        // Les clauses OR doivent être regroupées : sinon elles annulent les
        // autres filtres (statut, devise, scope SoftDeletes).
        return $query->where(function ($q) use ($like) {
            $q->where('nom', 'LIKE', $like)
                ->orWhere('email', 'LIKE', $like)
                ->orWhere('num_identification', 'LIKE', $like)
                ->orWhere('adresse', 'LIKE', $like);
        });
    }
}
