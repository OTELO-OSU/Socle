import { correspond, dansIntervalle, DIMENSIONS_PERSONNEL, type Contexte } from "./modele";
import { echelleCouleurs, NON_RENSEIGNE } from "./palette";
import type { TdbPersonnel } from "./types";

export type LegendeRH = "bap" | "corps" | "employeur" | "genre" | "statut" | "unite" | "plateforme";
export const LEGENDES_RH: { valeur: LegendeRH; libelle: string; cle: string }[] = [
    { valeur: "unite", libelle: "UMR", cle: "p.unite" },
    { valeur: "statut", libelle: "Statut", cle: "r.statut" },
    { valeur: "genre", libelle: "Genre", cle: "r.genre" },
    { valeur: "employeur", libelle: "Employeur", cle: "r.employeur" },
    { valeur: "corps", libelle: "Corps", cle: "r.corps" },
    { valeur: "bap", libelle: "BAP", cle: "r.bap" },
    { valeur: "plateforme", libelle: "Plateforme", cle: "p.plateforme" },
];

/** Valeur de la légende RH choisie pour une ligne de personnel. */
export function valeurLegendeRH(r: TdbPersonnel, legende: LegendeRH, ctx: Contexte): string {
    const p = ctx.plateformesParId.get(r.plateformeId);
    switch (legende) {
        case "unite": return p?.unite ?? NON_RENSEIGNE;
        case "plateforme": return p?.nom ?? NON_RENSEIGNE;
        default: return r[legende] ?? NON_RENSEIGNE;
    }
}

/** Personnels des plateformes retenues, filtrés par les filtres RH. */
export function personnelsFiltres(ctx: Contexte): TdbPersonnel[] {
    return ctx.donnees.personnels.filter((r) => ctx.idsPlateformes.has(r.plateformeId)
        && correspond(r, DIMENSIONS_PERSONNEL, ctx.filtres)
        && dansIntervalle(r.etp, ctx.intervalles["r.etp"])
        && dansIntervalle(r.age, ctx.intervalles["r.age"]));
}


/** Genre : couleurs fixes, identiques sur tous les visuels. */
export const COULEURS_GENRE: Record<"F" | "H", string> = { F: "#f47230", H: "#257de0" };

/** Couleur des valeurs d'une légende RH : l'UMR et le genre gardent leurs couleurs partagées. */
export function couleurLegendeRH(legende: LegendeRH, domaineOrdonne: string[], ctx: Contexte): (v: string) => string {
    if (legende === "unite") return ctx.couleurUnite;
    if (legende === "genre") {
        const autres = echelleCouleurs([]);
        return (v) => (v === "F" || v === "H" ? COULEURS_GENRE[v] : autres(v));
    }
    return echelleCouleurs(domaineOrdonne);
}
