import { createContext } from "react";
import { toPng } from "html-to-image";

/** Ce que chaque visuel exporté rappelle en pied d'image : page, sélections actives, année. */
export type InfosExport = {
    page: string;
    /** Résumé lisible des sélections et filtres actifs, vide si aucun */
    selections: string;
    annee: number | null;
};

export const ContexteExport = createContext<InfosExport>({ page: "", selections: "", annee: null });

/** Attribut posé sur les éléments à exclure de l'image (boutons, choix de légende...). */
export const ATTRIBUT_HORS_EXPORT = "data-hors-export";

export function nomFichier(page: string, titre: string, date = new Date()): string {
    const slug = (texte: string) => texte
        .normalize("NFD").replace(/[̀-ͯ]/g, "")
        .toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-+|-+$/g, "")
        .slice(0, 60);
    const jour = date.toISOString().slice(0, 10);
    return ["socle", slug(page), slug(titre) || "graphique", jour].filter(Boolean).join("_") + ".png";
}

export function piedImage(infos: InfosExport, date = new Date()): string {
    const morceaux = [
        "Socle · Tableaux de bord",
        infos.page,
        infos.annee ? `Année ${infos.annee}` : "Dernière année disponible",
        infos.selections ? `Sélections : ${infos.selections}` : "Aucune sélection",
        `Exporté le ${date.toLocaleDateString("fr-FR")}`,
    ];
    return morceaux.filter(Boolean).join(" — ");
}

/** Propriétés CSS des éléments SVG que la capture ne reprend pas d'elle-même (étiquettes des secteurs, grilles...). */
const PROPRIETES_SVG = ["fill", "stroke", "stroke-width", "stroke-dasharray", "opacity", "font-family", "font-size", "font-weight"];

/**
 * Recopie en style « en ligne » le style calculé des éléments SVG, le temps de la capture.
 * Renvoie la fonction qui rétablit les attributs d'origine.
 */
function figerStylesSvg(element: HTMLElement): () => void {
    const originaux: [SVGElement, string | null][] = [];
    element.querySelectorAll<SVGElement>("svg *").forEach((noeud) => {
        const calcule = getComputedStyle(noeud);
        originaux.push([noeud, noeud.getAttribute("style")]);
        for (const propriete of PROPRIETES_SVG) {
            const valeur = calcule.getPropertyValue(propriete);
            if (valeur) noeud.style.setProperty(propriete, valeur);
        }
    });
    return () => originaux.forEach(([noeud, style]) => (style === null ? noeud.removeAttribute("style") : noeud.setAttribute("style", style)));
}

/**
 * Rend un élément du DOM (cadre du visuel, SVG du graphique et légende HTML compris) en PNG
 * à double résolution, sur fond blanc, puis déclenche le téléchargement.
 */
export async function exporterPng(element: HTMLElement, fichier: string): Promise<void> {
    const retablir = figerStylesSvg(element);
    let url: string;
    try {
        url = await toPng(element, {
            pixelRatio: 2,
            backgroundColor: "#ffffff",
            cacheBust: true,
            filter: (noeud) => !(noeud instanceof Element && noeud.hasAttribute(ATTRIBUT_HORS_EXPORT)),
        });
    } finally {
        retablir();
    }
    const lien = document.createElement("a");
    lien.href = url;
    lien.download = fichier;
    document.body.appendChild(lien);
    lien.click();
    lien.remove();
}
