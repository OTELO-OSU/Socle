/**
 * Palette catégorielle validée (ordre fixe, jamais recyclée) : la couleur suit l'entité, pas son rang.
 * Au-delà de 8 catégories, les plus petites sont regroupées dans « Autres ».
 */
export const PALETTE = ["#257de0", "#f47230", "#00b894", "#f2a600", "#ee7fac", "#008a17", "#6a4ce2", "#ec4647"];
export const COULEUR_AUTRES = "#9e9e9e";
export const COULEUR_NON_RENSEIGNE = "#cfcfcf";
export const AUTRES = "Autres";
export const NON_RENSEIGNE = "Non renseigné";

/** Associe à chaque valeur d'un domaine (trié, complet, non filtré) une couleur stable. */
export function echelleCouleurs(domaine: string[]): (valeur: string) => string {
    const index = new Map<string, number>();
    domaine.filter((v) => v !== NON_RENSEIGNE && v !== AUTRES).forEach((v, i) => index.set(v, i));
    return (valeur: string) => {
        if (valeur === NON_RENSEIGNE) return COULEUR_NON_RENSEIGNE;
        const i = index.get(valeur);
        if (i === undefined || i >= PALETTE.length) return COULEUR_AUTRES;
        return PALETTE[i];
    };
}
