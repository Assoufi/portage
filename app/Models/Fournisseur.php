<?php

// app/Models/Fournisseur.php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Fournisseur extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'fournisseurs';

    protected $fillable = [
        'nom',
        'adresse',
        'ville',
        'email',
        'responsable',
        'ice',
        'rib',
        'iban',
        'swift_code',
        'signature',
        'logo',
        'footer',
        'taux',
        'statut',
    ];

    protected $casts = [
        'statut' => 'boolean',
        'taux' => 'float',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected $attributes = [
        'statut' => true,
        'taux' => 0.00,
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

    public function getTauxFormattedAttribute(): string
    {
        return number_format($this->taux, 2).' %';
    }

    public function getSignatureUrlAttribute(): ?string
    {
        return $this->signature ? Storage::disk('public')->url($this->signature) : null;
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo ? Storage::disk('public')->url($this->logo) : null;
    }

    // Mutateurs
    public function setFooterAttribute($value)
    {
        $trimmed = is_string($value) ? trim($value) : $value;
        $this->attributes['footer'] = ($trimmed === '' || $trimmed === null) ? null : $trimmed;
    }

    public function setTauxAttribute($value)
    {
        $this->attributes['taux'] = ($value === '' || $value === null) ? 0 : $value;
    }

    public function setEmailAttribute($value)
    {
        $this->attributes['email'] = $value ? strtolower(trim($value)) : null;
    }

    public function setIceAttribute($value)
    {
        $this->attributes['ice'] = strtoupper(trim($value));
    }

    public function setResponsableAttribute($value)
    {
        $this->attributes['responsable'] = $value ? trim($value) : null;
    }

    public function setIbanAttribute($value)
    {
        $this->attributes['iban'] = $value ? strtoupper(preg_replace('/\s+/', '', $value)) : null;
    }

    public function setSwiftCodeAttribute($value)
    {
        $this->attributes['swift_code'] = $value ? strtoupper(preg_replace('/\s+/', '', $value)) : null;
    }

    // Validation personnalisée pour ICE
    public static function validateIce($ice): bool
    {
        return strlen($ice) === 15 && preg_match('/^[A-Z0-9]{15}$/', $ice);
    }

    // Scopes
    public function scopeActif($query)
    {
        return $query->where('statut', true);
    }

    public function scopeRecherche($query, $terme)
    {
        $like = '%'.trim((string) $terme).'%';

        // Regroupement des OR : préserve les filtres statut et SoftDeletes.
        return $query->where(function ($q) use ($like) {
            $q->where('nom', 'LIKE', $like)
                ->orWhere('email', 'LIKE', $like)
                ->orWhere('ice', 'LIKE', $like)
                ->orWhere('iban', 'LIKE', $like)
                ->orWhere('adresse', 'LIKE', $like);
        });
    }
}
