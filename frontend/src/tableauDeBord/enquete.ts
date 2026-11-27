import { compterDistinct, type Contexte } from "./modele";
import { echelleCouleurs, NON_RENSEIGNE } from "./palette";
import type { TdbEnquete } from "./types";
import type { Part } from "./composants/vues";

export const ORDRE_TYPES = ["Expert", "Fréquent", "Régulier", "Occasionnel"];

export function ordonnerTypes(types: string[]): string[] {
    return [...types].sort((a, b) => {
        const ia = ORDRE_TYPES.indexOf(a), ib = ORDRE_TYPES.indexOf(b);
        if (a === NON_RENSEIGNE) return 1;
        if (b === NON_RENSEIGNE) return -1;
        return (ia === -1 ? 99 : ia) - (ib === -1 ? 99 : ib) || a.localeCompare(b, "fr");
    });
}

export const couleurTypes = echelleCouleurs(ORDRE_TYPES);

export function libellePlateforme(s: TdbEnquete, ctx: Contexte): string {
    return (s.plateformeId !== null ? ctx.plateformesParId.get(s.plateformeId)?.nom : null) ?? s.plateforme ?? NON_RENSEIGNE;
}

export function unitePlateforme(s: TdbEnquete, ctx: Contexte): string {
    return (s.plateformeId !== null ? ctx.plateformesParId.get(s.plateformeId)?.unite : null) ?? NON_RENSEIGNE;
}

/** Répondants distincts par plateforme, chaque part colorée selon l'UMR de la plateforme. */
export function utilisateursParPlateforme(lignes: TdbEnquete[], ctx: Contexte): Part[] {
    const couleurUnite = ctx.couleurUnite;
    const m = compterDistinct(lignes, (s) => [libellePlateforme(s, ctx)], (s) => s.reponse);
    const unites = new Map(lignes.map((s) => [libellePlateforme(s, ctx), unitePlateforme(s, ctx)]));
    return [...m.entries()]
        .sort((a, b) => (unites.get(a[0]) ?? "").localeCompare(unites.get(b[0]) ?? "", "fr") || b[1] - a[1])
        .map(([libelle, valeur]) => ({ libelle, valeur, couleur: couleurUnite(unites.get(libelle) ?? NON_RENSEIGNE) }));
}

export function partsTypes(lignes: TdbEnquete[]): Part[] {
    const m = compterDistinct(lignes, (s) => [s.typeUtilisateur ?? NON_RENSEIGNE], (s) => `${s.reponse}|${s.plateformeId ?? s.plateforme}`);
    return ordonnerTypes([...m.keys()]).map((t) => ({ libelle: t, valeur: m.get(t) ?? 0, couleur: couleurTypes(t) }));
}


/** Légende « couleur = UMR / laboratoire » pour des parts colorées par groupe. */
export function groupesUnites(libelles: string[], ctx: Contexte): { libelle: string; couleur: string }[] {
    return [...new Set(libelles)].sort((a, b) => a.localeCompare(b, "fr")).map((l) => ({ libelle: l, couleur: ctx.couleurUnite(l) }));
}
