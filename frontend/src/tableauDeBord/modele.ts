import { AUTRES, NON_RENSEIGNE } from "./palette";
import type { Cle, TdbDonnees, TdbEnquete, TdbEquipement, TdbPersonnel, TdbPlateforme } from "./types";

/** Valeurs retenues par filtre (clé = « entité.dimension »). Un filtre vide = pas de filtre. */
export type Filtres = Record<string, string[]>;
/** Intervalles numériques [min, max] (clé = « entité.mesure »). */
export type Intervalles = Record<string, [number, number]>;

export type Dimension<T> = {
    cle: string;
    libelle: string;
    valeurs: (x: T) => string[];
};

const nr = (v: string | null | undefined): string => (v && v.trim() !== "" ? v.trim() : NON_RENSEIGNE);
const ouiNon = (v: boolean | null | undefined): string => (v === null || v === undefined ? NON_RENSEIGNE : v ? "Oui" : "Non");
const liste = (v: string[]): string[] => (v.length ? v : [NON_RENSEIGNE]);

export const TRANCHES_COUT = ["< 20 k€", "20 k€ – 100 k€", "100 k€ – 500 k€", "> 500 k€"];
export function trancheCout(cout: number | null): string {
    if (cout === null) return NON_RENSEIGNE;
    if (cout < 20000) return TRANCHES_COUT[0];
    if (cout < 100000) return TRANCHES_COUT[1];
    if (cout <= 500000) return TRANCHES_COUT[2];
    return TRANCHES_COUT[3];
}

export function classeAge(age: number | null): string {
    if (age === null) return NON_RENSEIGNE;
    const debut = Math.floor(age / 5) * 5;
    return `${debut}-${debut + 4} ans`;
}

export const LIBELLES_UTILISATION: Record<string, string> = {
    equipeOperante: "Équipe opérante",
    collaborationInterne: "Collaboration interne/académique",
    collaborationExterne: "Collaboration externe",
    prestation: "Prestation",
};

/** Libellé de l'instance Socle d'une plateforme (filtre « Instance »). */
export const INSTANCE_LOCALE = "Cette instance";
export const libelleInstance = (p: TdbPlateforme): string => p.instance ?? INSTANCE_LOCALE;

/** Dimensions portées par la plateforme : elles filtrent toutes les pages. */
export const DIMENSIONS_PLATEFORME: Dimension<TdbPlateforme>[] = [
    { cle: "p.instance", libelle: "Instance Socle", valeurs: (p) => [libelleInstance(p)] },
    { cle: "p.unite", libelle: "UMR / UAR", valeurs: (p) => [p.unite] },
    { cle: "p.plateforme", libelle: "Plateforme / plateau / pôle", valeurs: (p) => [p.nom] },
    { cle: "p.reseau", libelle: "Réseau", valeurs: (p) => liste(p.reseaux) },
    { cle: "p.instrumentNational", libelle: "Instrument national", valeurs: (p) => [p.instrumentNational ? "Oui" : "Non"] },
    { cle: "p.labellisationType", libelle: "Type de labellisation", valeurs: (p) => liste([...new Set(p.labellisations.map((l) => l.type))]) },
    { cle: "p.labellisation", libelle: "Labellisation", valeurs: (p) => liste(p.labellisations.map((l) => l.nom)) },
    { cle: "p.observatoireType", libelle: "Type d'observatoire", valeurs: (p) => liste([...new Set(p.observatoires.map((o) => o.type))]) },
    { cle: "p.observatoire", libelle: "Observatoire", valeurs: (p) => liste(p.observatoires.map((o) => o.nom)) },
    { cle: "p.tag", libelle: "Tag", valeurs: (p) => liste(p.tags) },
];

export const DIMENSIONS_EQUIPEMENT: Dimension<TdbEquipement>[] = [
    { cle: "e.tranche", libelle: "Tranche de coût", valeurs: (e) => [trancheCout(e.cout)] },
    { cle: "e.marque", libelle: "Marque", valeurs: (e) => [nr(e.marque)] },
    { cle: "e.cper", libelle: "CPER", valeurs: (e) => [ouiNon(e.cper)] },
    { cle: "e.financeur", libelle: "Financeurs / acheteurs", valeurs: (e) => liste(e.financeurs) },
    { cle: "e.origine", libelle: "Commercial ou fait maison", valeurs: (e) => [nr(e.origine)] },
    { cle: "e.critique", libelle: "Équipement critique", valeurs: (e) => [ouiNon(e.critique)] },
    { cle: "e.modeAcces", libelle: "Accès à l'équipement", valeurs: (e) => [nr(e.modeAcces)] },
];

export const DIMENSIONS_PERSONNEL: Dimension<TdbPersonnel>[] = [
    { cle: "r.statut", libelle: "Statut", valeurs: (r) => [nr(r.statut)] },
    { cle: "r.corps", libelle: "Corps", valeurs: (r) => [nr(r.corps)] },
    { cle: "r.genre", libelle: "Genre", valeurs: (r) => [nr(r.genre)] },
    { cle: "r.bap", libelle: "BAP", valeurs: (r) => [nr(r.bap)] },
    { cle: "r.employeur", libelle: "Employeur", valeurs: (r) => [nr(r.employeur)] },
];

export const DIMENSIONS_ENQUETE: Dimension<TdbEnquete>[] = [
    { cle: "s.enquete", libelle: "Enquête", valeurs: (s) => [s.enquete] },
    { cle: "s.laboratoire", libelle: "Laboratoire", valeurs: (s) => [nr(s.laboratoire)] },
    { cle: "s.profil", libelle: "Profil (corps)", valeurs: (s) => [nr(s.profil)] },
    { cle: "s.statut", libelle: "Statut", valeurs: (s) => [nr(s.statut)] },
    { cle: "s.equipe", libelle: "Équipes / thèmes / axes", valeurs: (s) => [nr(s.equipe)] },
    { cle: "s.typeUtilisateur", libelle: "Type d'utilisateur", valeurs: (s) => [nr(s.typeUtilisateur)] },
    { cle: "s.observatoire", libelle: "Observatoire (enquête)", valeurs: (s) => [nr(s.observatoire)] },
];

export function correspond<T>(x: T, dimensions: Dimension<T>[], filtres: Filtres): boolean {
    for (const d of dimensions) {
        const retenues = filtres[d.cle];
        if (retenues && retenues.length && !d.valeurs(x).some((v) => retenues.includes(v))) {
            return false;
        }
    }
    return true;
}

export function dansIntervalle(valeur: number | null, intervalle: [number, number] | undefined): boolean {
    if (!intervalle) return true;
    if (valeur === null) return false;
    return valeur >= intervalle[0] && valeur <= intervalle[1];
}

/** Valeurs possibles d'une dimension sur le jeu complet, de la plus fréquente à la moins fréquente (ordre stable des couleurs). */
export function domaine<T>(lignes: T[], valeurs: (x: T) => string[], poids: (x: T) => number = () => 1): string[] {
    const total = new Map<string, number>();
    for (const l of lignes) for (const v of valeurs(l)) total.set(v, (total.get(v) ?? 0) + poids(l));
    return [...total.entries()]
        .sort((a, b) => (a[0] === NON_RENSEIGNE ? 1 : b[0] === NON_RENSEIGNE ? -1 : b[1] - a[1] || a[0].localeCompare(b[0], "fr")))
        .map(([v]) => v);
}

export function somme<T>(lignes: T[], valeur: (x: T) => number | null): number {
    return lignes.reduce((acc, l) => acc + (valeur(l) ?? 0), 0);
}

/** Agrège (somme ou comptage distinct) par catégorie. */
export function agreger<T>(lignes: T[], categories: (x: T) => string[], valeur: (x: T) => number = () => 1): Map<string, number> {
    const m = new Map<string, number>();
    for (const l of lignes) for (const c of categories(l)) m.set(c, (m.get(c) ?? 0) + valeur(l));
    return m;
}

export function compterDistinct<T>(lignes: T[], categories: (x: T) => string[], identifiant: (x: T) => string | number): Map<string, number> {
    const ensembles = new Map<string, Set<string | number>>();
    for (const l of lignes) {
        for (const c of categories(l)) {
            if (!ensembles.has(c)) ensembles.set(c, new Set());
            ensembles.get(c)!.add(identifiant(l));
        }
    }
    return new Map([...ensembles.entries()].map(([c, s]) => [c, s.size]));
}

/** Garde les n-1 premières catégories du domaine et regroupe les autres dans « Autres ». */
export function regrouper(valeur: string, domaineOrdonne: string[], max = 8): string {
    if (valeur === NON_RENSEIGNE) return valeur;
    const utiles = domaineOrdonne.filter((v) => v !== NON_RENSEIGNE);
    if (utiles.length <= max) return valeur;
    return utiles.indexOf(valeur) < max - 1 ? valeur : AUTRES;
}

export type Contexte = {
    donnees: TdbDonnees;
    plateformesParId: Map<Cle, TdbPlateforme>;
    /** Plateformes retenues par les filtres globaux */
    plateformes: TdbPlateforme[];
    idsPlateformes: Set<Cle>;
    filtres: Filtres;
    intervalles: Intervalles;
    /** Couleur stable de chaque UMR / laboratoire, partagée par toutes les pages. */
    couleurUnite: (unite: string) => string;
    basculer: (cle: string, valeur: string) => void;
    definir: (cle: string, valeurs: string[]) => void;
    definirIntervalle: (cle: string, intervalle: [number, number] | null) => void;
};

export const formatEuros = (v: number): string =>
    v >= 1e6 ? `${(v / 1e6).toLocaleString("fr-FR", { maximumFractionDigits: 1 })} M€`
        : v >= 1e3 ? `${(v / 1e3).toLocaleString("fr-FR", { maximumFractionDigits: 0 })} k€`
            : `${v.toLocaleString("fr-FR", { maximumFractionDigits: 0 })} €`;

export const formatNombre = (v: number, decimales = 0): string => v.toLocaleString("fr-FR", { maximumFractionDigits: decimales, minimumFractionDigits: decimales });

export const formatPourcent = (v: number): string => `${(v * 100).toLocaleString("fr-FR", { maximumFractionDigits: 0 })} %`;

/** Réponses d'enquête retenues : filtres d'enquête + filtres de plateforme (les réponses non rattachées
 *  à une plateforme Socle ne sont gardées que si aucun filtre de plateforme n'est actif). */
export function enquetesFiltrees(ctx: Contexte, garder: (s: TdbEnquete) => boolean = () => true): TdbEnquete[] {
    const filtrePlateformeActif = Object.entries(ctx.filtres).some(([cle, v]) => cle.startsWith("p.") && v.length > 0);
    return ctx.donnees.enquetes.filter((s) => garder(s)
        && correspond(s, DIMENSIONS_ENQUETE, ctx.filtres)
        && (s.plateformeId !== null ? ctx.idsPlateformes.has(s.plateformeId) : !filtrePlateformeActif));
}

export const estEnqueteObservatoire = (s: TdbEnquete): boolean => s.observatoire !== null && s.observatoire !== "";
