import type { VueTableau } from "./Panneaux";

export type Part = { libelle: string; valeur: number; couleur: string };
export type Serie = { libelle: string; valeurs: number[]; couleur: string };

/** Atténue une couleur quand une sélection est active et que l'élément n'en fait pas partie. */
export const attenuer = (couleur: string, actif: boolean): string => (actif ? couleur : `${couleur}40`);

/** Construit la vue tableau associée à un graphique en parts. */
export function vueParts(parts: Part[], libelleCategorie: string, libelleValeur: string, format?: (v: number) => string): VueTableau {
    return {
        colonnes: [
            { cle: "c", libelle: libelleCategorie, valeur: (l) => l.c },
            { cle: "v", libelle: libelleValeur, valeur: (l) => l.v, numerique: true, format },
        ],
        lignes: parts.map((p) => ({ c: p.libelle, v: p.valeur })),
    };
}

/** Construit la vue tableau associée à des barres empilées. */
export function vueSeries(categories: string[], series: Serie[], libelleCategorie: string, format?: (v: number) => string): VueTableau {
    return {
        colonnes: [
            { cle: "c", libelle: libelleCategorie, valeur: (l) => l.c },
            ...series.map((s, i) => ({ cle: `s${i}`, libelle: s.libelle, valeur: (l: Record<string, string | number>) => l[`s${i}`], numerique: true, format })),
        ],
        lignes: categories.map((c, j) => Object.fromEntries([["c", c], ...series.map((s, i) => [`s${i}`, Math.abs(s.valeurs[j])])])),
    };
}
