import { Alert } from "@mui/material";
import type { Contexte } from "../modele";

export function AucuneEnquete({ ctx }: { ctx: Contexte }) {
    if (ctx.donnees.enquetes.length) return null;
    return <Alert severity="info">Aucune réponse d'enquête disponible : un administrateur peut importer le fichier « enquêtes » dans Admin › Tableaux de bord.</Alert>;
}
