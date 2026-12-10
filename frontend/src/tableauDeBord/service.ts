import { useQuery } from "@tanstack/react-query";
import { symfony } from "../utils/axios";
import type { RapportImport, TdbDonnees, TdbImportInfo, TypeImport } from "./types";

export async function fetchDonneesTableauDeBord(annee: number | null, moissonnees: boolean): Promise<TdbDonnees> {
    const { data } = await symfony.get<TdbDonnees>("/tableau-de-bord/donnees", {
        params: { ...(annee ? { annee } : {}), ...(moissonnees ? {} : { moissonnees: 0 }) },
    });
    return data;
}

export function useDonneesTableauDeBord(annee: number | null, moissonnees: boolean) {
    return useQuery({
        queryKey: ["tableau-de-bord", annee, moissonnees],
        queryFn: () => fetchDonneesTableauDeBord(annee, moissonnees),
        staleTime: 5 * 60 * 1000,
        // garde l'affichage précédent pendant le rechargement (changement d'année ou de périmètre)
        placeholderData: (precedentes) => precedentes,
    });
}

export async function fetchImports(): Promise<{ types: Record<TypeImport, string[]>; imports: Partial<Record<TypeImport, TdbImportInfo>> }> {
    const { data } = await symfony.get("/admin/tableau-de-bord/imports");
    return data;
}

export async function importerFichier(type: TypeImport, fichier: File, simulation: boolean): Promise<RapportImport> {
    const formData = new FormData();
    formData.append("fichier", fichier);
    const { data } = await symfony.post<RapportImport>(`/admin/tableau-de-bord/import/${type}`, formData, {
        params: simulation ? { simulation: 1 } : {},
        headers: { "Content-Type": "multipart/form-data" },
    });
    return data;
}

export async function viderImport(type: TypeImport): Promise<void> {
    await symfony.delete(`/admin/tableau-de-bord/import/${type}`);
}

export async function telechargerModele(type: TypeImport): Promise<void> {
    const response = await symfony.get(`/admin/tableau-de-bord/modele/${type}`, { responseType: "blob" });
    const url = window.URL.createObjectURL(response.data as Blob);
    const lien = document.createElement("a");
    lien.href = url;
    lien.download = `modele_${type}.csv`;
    document.body.appendChild(lien);
    lien.click();
    lien.remove();
    window.URL.revokeObjectURL(url);
}
