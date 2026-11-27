import { Box } from "@mui/material";
import { BarChart } from "@mui/x-charts/BarChart";
import { PieChart } from "@mui/x-charts/PieChart";
import { ScatterChart } from "@mui/x-charts/ScatterChart";
import { Indisponible } from "./Panneaux";
import { attenuer, type Part, type Serie } from "./vues";


/** Anneau ou secteurs ; un clic sur une part bascule le filtre correspondant. */
export function Secteurs({ parts, selection = [], onSelection, format = (v) => v.toLocaleString("fr-FR"), anneau = true, hauteur = 260, legende = true, groupes }: {
    parts: Part[];
    selection?: string[];
    onSelection?: (libelle: string) => void;
    format?: (v: number) => string;
    anneau?: boolean;
    hauteur?: number;
    legende?: boolean;
    /** Légende par groupe de couleur, quand les parts sont trop nombreuses pour une légende par part. */
    groupes?: { libelle: string; couleur: string }[];
}) {
    const visibles = parts.filter((p) => p.valeur > 0);
    const total = visibles.reduce((a, p) => a + p.valeur, 0);
    if (!total) return <Indisponible message="Aucune donnée pour cette sélection." />;
    return (
        <Box sx={{ width: "100%" }}>
            <PieChart
                height={hauteur}
                hideLegend={!legende}
                series={[{
                    data: visibles.map((p, i) => ({
                        id: i,
                        value: p.valeur,
                        label: p.libelle,
                        color: attenuer(p.couleur, selection.length === 0 || selection.includes(p.libelle)),
                    })),
                    innerRadius: anneau ? "55%" : 0,
                    outerRadius: "95%",
                    paddingAngle: 1,
                    cornerRadius: 3,
                    arcLabel: (item) => (item.value / total >= 0.06 ? `${Math.round((item.value / total) * 100)} %` : ""),
                    arcLabelMinAngle: 18,
                    valueFormatter: (item) => `${format(item.value)} (${((item.value / total) * 100).toLocaleString("fr-FR", { maximumFractionDigits: 1 })} %)`,
                    highlightScope: { fade: "global", highlight: "item" },
                }]}
                onItemClick={(_e, id) => onSelection?.(visibles[id.dataIndex].libelle)}
                slotProps={{ legend: { direction: "vertical", position: { vertical: "middle", horizontal: "end" } } }}
                sx={{ "& .MuiPieChart-arcLabel, & .MuiPieArcLabel-root": { fill: "#fff", fontSize: 12, fontWeight: 600 }, cursor: onSelection ? "pointer" : "default" }}
            />
            {groupes && groupes.length > 0 && (
                <Box sx={{ display: "flex", flexWrap: "wrap", gap: 1.5, justifyContent: "center", mt: 0.5 }}>
                    {groupes.map((g) => (
                        <Box key={g.libelle} sx={{ display: "flex", alignItems: "center", gap: 0.5, fontSize: 12, color: "text.secondary" }}>
                            <Box component="span" sx={{ width: 10, height: 10, borderRadius: "50%", bgcolor: g.couleur }} />
                            {g.libelle}
                        </Box>
                    ))}
                </Box>
            )}
        </Box>
    );
}


/**
 * Barres empilées. Clic sur une barre : bascule la catégorie (axe) ; si `onSerie` est fourni,
 * bascule plutôt la série (couleur) cliquée.
 */
export function BarresEmpilees({ categories, series, horizontal = false, hauteur = 320, format = (v) => v.toLocaleString("fr-FR"), selectionCategories = [], selectionSeries = [], onCategorie, onSerie, largeurAxe = 150, empiler = true }: {
    categories: string[];
    series: Serie[];
    horizontal?: boolean;
    hauteur?: number;
    format?: (v: number) => string;
    selectionCategories?: string[];
    selectionSeries?: string[];
    onCategorie?: (categorie: string) => void;
    onSerie?: (serie: string) => void;
    largeurAxe?: number;
    empiler?: boolean;
}) {
    if (!categories.length || !series.length) return <Indisponible message="Aucune donnée pour cette sélection." />;
    const incliner = !horizontal && categories.length > 12;
    const axeBande = {
        scaleType: "band" as const,
        data: categories,
        tickLabelStyle: incliner ? { fontSize: 11, angle: -45, textAnchor: "end" as const } : { fontSize: 11 },
    };
    const axeValeur = { valueFormatter: (v: number) => format(Math.abs(v)), tickLabelStyle: { fontSize: 11 } };
    const actifCategorie = (c: string) => selectionCategories.length === 0 || selectionCategories.includes(c);
    return (
        <Box sx={{ width: "100%", height: hauteur }}>
            <BarChart
                height={hauteur}
                layout={horizontal ? "horizontal" : "vertical"}
                xAxis={horizontal ? [axeValeur] : [{ ...axeBande, height: incliner ? 90 : 30 }]}
                yAxis={horizontal ? [{ ...axeBande, width: largeurAxe }] : [axeValeur]}
                hideLegend={series.length < 2}
                series={series.map((s) => ({
                    id: s.libelle,
                    label: s.libelle,
                    data: s.valeurs,
                    stack: empiler ? "total" : undefined,
                    color: attenuer(s.couleur, selectionSeries.length === 0 || selectionSeries.includes(s.libelle)),
                    colorGetter: ({ dataIndex }: { dataIndex: number }) =>
                        attenuer(s.couleur, (selectionSeries.length === 0 || selectionSeries.includes(s.libelle)) && actifCategorie(categories[dataIndex])),
                    valueFormatter: (v: number | null) => (v === null || v === 0 ? null : format(Math.abs(v))),
                }))}
                borderRadius={3}
                grid={horizontal ? { vertical: true } : { horizontal: true }}
                onItemClick={(_e, item) => {
                    if (onSerie) onSerie(String(item.seriesId));
                    else onCategorie?.(categories[item.dataIndex]);
                }}
                slotProps={{ legend: { position: { vertical: "top", horizontal: "center" } } }}
                sx={{
                    cursor: onCategorie || onSerie ? "pointer" : "default",
                    "& .MuiChartsGrid-line": { strokeDasharray: "3 3", opacity: 0.5 },
                }}
            />
        </Box>
    );
}

/** Pyramide des âges : hommes à gauche, femmes à droite. */
export function Pyramide({ classes, hommes, femmes, hauteur = 340 }: { classes: string[]; hommes: number[]; femmes: number[]; hauteur?: number }) {
    if (!classes.length) return <Indisponible message="Aucune donnée pour cette sélection." />;
    return (
        <BarresEmpilees
            categories={classes}
            horizontal
            hauteur={hauteur}
            largeurAxe={80}
            series={[
                { libelle: "Hommes", valeurs: hommes.map((v) => -v), couleur: "#257de0" },
                { libelle: "Femmes", valeurs: femmes, couleur: "#f47230" },
            ]}
        />
    );
}

export type Point = { x: number; y: number; libelle: string; groupe: string };

export function Nuage({ points, couleurs, titreX, titreY, hauteur = 320, onPoint }: {
    points: Point[];
    couleurs: (groupe: string) => string;
    titreX: string;
    titreY: string;
    hauteur?: number;
    onPoint?: (p: Point) => void;
}) {
    if (!points.length) return <Indisponible message="Aucune donnée pour cette sélection." />;
    const groupes = [...new Set(points.map((p) => p.groupe))];
    const parGroupe = groupes.map((g) => points.filter((p) => p.groupe === g));
    return (
        <Box sx={{ width: "100%", height: hauteur }}>
            <ScatterChart
                height={hauteur}
                xAxis={[{ label: titreX }]}
                yAxis={[{ label: titreY }]}
                grid={{ horizontal: true, vertical: true }}
                series={parGroupe.map((pts, i) => ({
                    id: groupes[i],
                    label: groupes[i],
                    color: couleurs(groupes[i]),
                    markerSize: 6,
                    data: pts.map((p, j) => ({ id: `${groupes[i]}-${j}`, x: p.x, y: p.y })),
                    valueFormatter: (v: { x: number; y: number } | null, ctx: { dataIndex: number }) =>
                        v ? `${pts[ctx.dataIndex].libelle} : ${v.x.toLocaleString("fr-FR")} utilisateurs, ${v.y.toLocaleString("fr-FR", { maximumFractionDigits: 2 })} ETP` : "",
                }))}
                onItemClick={(_e: unknown, item: { seriesId: string | number; dataIndex: number } | null) => {
                    if (!item) return;
                    const g = parGroupe[groupes.indexOf(String(item.seriesId))];
                    if (g && onPoint) onPoint(g[item.dataIndex]);
                }}
                slotProps={{ legend: { position: { vertical: "top", horizontal: "center" } } }}
                sx={{ "& .MuiChartsGrid-line": { strokeDasharray: "3 3", opacity: 0.5 } }}
            />
        </Box>
    );
}
