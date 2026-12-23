<?php

namespace App\Support;

/**
 * Met en forme le rapport d'import des missions (texte brut affiché en Blade).
 */
class MissionImportReport
{
    public static function format(array $rapport): string
    {
        $lignes = [
            "Rapport d'import des missions",
            '',
            'Lignes lues : '.$rapport['lignes'],
            'Missions créées : '.$rapport['creees'],
            'Missions mises à jour : '.$rapport['mises_a_jour'],
            'IDs des missions mises à jour : '.(empty($rapport['ids_mises_a_jour'])
                ? 'aucune'
                : implode(', ', $rapport['ids_mises_a_jour'])),
            'Lignes invalides : '.$rapport['invalides'],
            'Colonnes ignorées ('.$rapport['ignorees'].') : '.(empty($rapport['colonnes_ignorees'])
                ? 'aucune'
                : implode(', ', $rapport['colonnes_ignorees'])),
        ];

        $invalides = array_filter(
            $rapport['details'] ?? [],
            fn (array $detail) => ($detail['statut'] ?? null) === 'invalide'
        );

        $lignes[] = '';

        if ($invalides === []) {
            $lignes[] = 'Aucune ligne invalide.';

            return implode("\n", $lignes);
        }

        $lignes[] = 'Détail des lignes invalides :';

        foreach ($invalides as $detail) {
            $nom = trim((string) ($detail['nom'] ?? ''));

            $lignes[] = '- Ligne '.($detail['ligne'] ?? '?')
                .($nom !== '' ? ' ('.$nom.')' : '')
                .' : '.($detail['message'] ?? 'Ligne invalide.');
        }

        return implode("\n", $lignes);
    }
}
