import { Box, IconButton, Paper, Table, TableBody, TableCell, TableContainer, TableHead, TableRow, TableSortLabel, Tooltip, Typography } from "@mui/material";
import TableChartOutlinedIcon from "@mui/icons-material/TableChartOutlined";
import InsertChartOutlinedIcon from "@mui/icons-material/InsertChartOutlined";
import { useMemo, useState, type ReactNode } from "react";

/** Indicateur chiffré (« carte » Power BI). */
export function Carte({ valeur, libelle, aide }: { valeur: string; libelle: string; aide?: string }) {
    return (
        <Paper variant="outlined" sx={{ px: 2, py: 1.5, minWidth: 140, flex: "1 1 140px" }}>
            <Typography variant="h5" component="p" sx={{ fontWeight: 600, color: "text.primary", lineHeight: 1.2 }}>
                {valeur}
            </Typography>
            <Typography variant="body2" color="text.secondary" title={aide}>
                {libelle}
            </Typography>
        </Paper>
    );
}

export type Colonne<T> = {
    cle: string;
    libelle: string;
    valeur: (l: T) => string | number | null;
    format?: (v: number) => string;
    numerique?: boolean;
};

/** Tableau triable, avec défilement vertical. */
export function TableDonnees<T>({ colonnes, lignes, hauteur = 320, total }: { colonnes: Colonne<T>[]; lignes: T[]; hauteur?: number; total?: ReactNode }) {
    const [tri, setTri] = useState<{ cle: string; sens: "asc" | "desc" } | null>(null);
    const triees = useMemo(() => {
        if (!tri) return lignes;
        const col = colonnes.find((c) => c.cle === tri.cle);
        if (!col) return lignes;
        const signe = tri.sens === "asc" ? 1 : -1;
        return [...lignes].sort((a, b) => {
            const va = col.valeur(a);
            const vb = col.valeur(b);
            if (va === null) return 1;
            if (vb === null) return -1;
            return (typeof va === "number" && typeof vb === "number" ? va - vb : String(va).localeCompare(String(vb), "fr")) * signe;
        });
    }, [lignes, tri, colonnes]);
    const affichees = triees.slice(0, 2000);

    return (
        <Box>
            <TableContainer sx={{ maxHeight: hauteur }}>
                <Table size="small" stickyHeader>
                    <TableHead>
                        <TableRow>
                            {colonnes.map((c) => (
                                <TableCell key={c.cle} align={c.numerique ? "right" : "left"} sx={{ fontWeight: 600, whiteSpace: "nowrap" }}>
                                    <TableSortLabel
                                        active={tri?.cle === c.cle}
                                        direction={tri?.cle === c.cle ? tri.sens : "asc"}
                                        onClick={() => setTri((t) => ({ cle: c.cle, sens: t?.cle === c.cle && t.sens === "asc" ? "desc" : "asc" }))}
                                    >
                                        {c.libelle}
                                    </TableSortLabel>
                                </TableCell>
                            ))}
                        </TableRow>
                    </TableHead>
                    <TableBody>
                        {affichees.map((l, i) => (
                            <TableRow key={i} hover>
                                {colonnes.map((c) => {
                                    const v = c.valeur(l);
                                    return (
                                        <TableCell key={c.cle} align={c.numerique ? "right" : "left"}>
                                            {v === null ? "—" : typeof v === "number" && c.format ? c.format(v) : v}
                                        </TableCell>
                                    );
                                })}
                            </TableRow>
                        ))}
                        {affichees.length === 0 && (
                            <TableRow>
                                <TableCell colSpan={colonnes.length}>
                                    <Typography variant="body2" color="text.secondary">Aucune donnée pour cette sélection.</Typography>
                                </TableCell>
                            </TableRow>
                        )}
                    </TableBody>
                </Table>
            </TableContainer>
            <Typography variant="caption" color="text.secondary" component="div" sx={{ mt: 0.5 }}>
                {lignes.length.toLocaleString("fr-FR")} ligne{lignes.length > 1 ? "s" : ""}
                {lignes.length > affichees.length ? ` (2 000 premières affichées)` : ""}
                {total ? <> · {total}</> : null}
            </Typography>
        </Box>
    );
}

export type VueTableau = { colonnes: Colonne<Record<string, string | number>>[]; lignes: Record<string, string | number>[] };

/** Cadre d'un visuel : titre, actions, et bascule graphique / tableau de données (accessibilité). */
export function Panneau({ titre, sousTitre, actions, children, vueTableau, sx }: {
    titre: string;
    sousTitre?: string;
    actions?: ReactNode;
    children: ReactNode;
    vueTableau?: VueTableau;
    sx?: object;
}) {
    const [tableau, setTableau] = useState(false);
    return (
        <Paper variant="outlined" sx={{ p: 2, display: "flex", flexDirection: "column", minWidth: 0, ...sx }}>
            <Box sx={{ display: "flex", alignItems: "flex-start", gap: 1, mb: 1 }}>
                <Box sx={{ flex: 1, minWidth: 0 }}>
                    <Typography variant="subtitle1" component="h3" sx={{ fontWeight: 600 }}>{titre}</Typography>
                    {sousTitre && <Typography variant="caption" color="text.secondary">{sousTitre}</Typography>}
                </Box>
                {actions}
                {vueTableau && (
                    <Tooltip title={tableau ? "Afficher le graphique" : "Afficher les données"}>
                        <IconButton size="small" onClick={() => setTableau((t) => !t)} aria-label={tableau ? "Afficher le graphique" : "Afficher les données"}>
                            {tableau ? <InsertChartOutlinedIcon fontSize="small" /> : <TableChartOutlinedIcon fontSize="small" />}
                        </IconButton>
                    </Tooltip>
                )}
            </Box>
            {tableau && vueTableau ? <TableDonnees colonnes={vueTableau.colonnes} lignes={vueTableau.lignes} /> : children}
        </Paper>
    );
}

/** Message affiché à la place d'un visuel quand ses données ne sont pas disponibles. */
export function Indisponible({ message }: { message: string }) {
    return (
        <Box sx={{ minHeight: 160, display: "flex", alignItems: "center", justifyContent: "center", textAlign: "center", px: 2 }}>
            <Typography variant="body2" color="text.secondary">{message}</Typography>
        </Box>
    );
}
