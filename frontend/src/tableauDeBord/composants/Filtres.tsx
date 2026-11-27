import { Autocomplete, Box, Button, Chip, Slider, TextField, ToggleButton, ToggleButtonGroup, Typography } from "@mui/material";
import FilterAltOffIcon from "@mui/icons-material/FilterAltOff";
import { useEffect, useState } from "react";
import type { Dimension, Filtres, Intervalles } from "../modele";

/** Liste déroulante à choix multiples (« segment » Power BI). */
export function FiltreMulti({ libelle, options, valeurs, onChange, largeur = 220 }: {
    libelle: string;
    options: string[];
    valeurs: string[];
    onChange: (v: string[]) => void;
    largeur?: number;
}) {
    return (
        <Autocomplete
            multiple
            size="small"
            limitTags={1}
            options={options}
            value={valeurs}
            onChange={(_e, v) => onChange(v)}
            disableCloseOnSelect
            sx={{ width: largeur }}
            renderInput={(params) => <TextField {...params} label={libelle} placeholder={valeurs.length ? "" : "Tout"} />}
            noOptionsText="Aucune valeur"
        />
    );
}

/** Curseur à deux bornes avec saisie directe. */
export function FiltreIntervalle({ libelle, min, max, valeur, onChange, pas = 1, format = (v) => v.toLocaleString("fr-FR"), largeur = 240 }: {
    libelle: string;
    min: number;
    max: number;
    valeur: [number, number] | undefined;
    onChange: (v: [number, number] | null) => void;
    pas?: number;
    format?: (v: number) => string;
    largeur?: number;
}) {
    const [local, setLocal] = useState<[number, number]>(valeur ?? [min, max]);
    useEffect(() => setLocal(valeur ?? [min, max]), [valeur, min, max]);
    if (!(max > min)) return null;
    const valider = (v: [number, number]) => onChange(v[0] <= min && v[1] >= max ? null : v);
    return (
        <Box sx={{ width: largeur, px: 1 }}>
            <Typography variant="caption" color="text.secondary">
                {libelle} : {format(local[0])} – {format(local[1])}
            </Typography>
            <Slider
                size="small"
                min={min}
                max={max}
                step={pas}
                value={local}
                onChange={(_e, v) => setLocal(v as [number, number])}
                onChangeCommitted={(_e, v) => valider(v as [number, number])}
                valueLabelDisplay="auto"
                valueLabelFormat={format}
                getAriaLabel={(i) => `${libelle} ${i === 0 ? "minimum" : "maximum"}`}
            />
        </Box>
    );
}

/** Choix exclusif (paramètre de champ Power BI : légende, unité...). */
export function ChoixBoutons<T extends string>({ libelle, options, valeur, onChange }: {
    libelle: string;
    options: { valeur: T; libelle: string }[];
    valeur: T;
    onChange: (v: T) => void;
}) {
    return (
        <Box sx={{ display: "flex", alignItems: "center", gap: 1, flexWrap: "wrap" }}>
            <Typography variant="caption" color="text.secondary">{libelle}</Typography>
            <ToggleButtonGroup size="small" exclusive value={valeur} onChange={(_e, v) => v && onChange(v as T)}>
                {options.map((o) => (
                    <ToggleButton key={o.valeur} value={o.valeur} sx={{ py: 0.25, px: 1, textTransform: "none" }}>{o.libelle}</ToggleButton>
                ))}
            </ToggleButtonGroup>
        </Box>
    );
}

/** Rangée de filtres pour un ensemble de dimensions. */
export function RangeeFiltres<T>({ dimensions, lignes, filtres, definir, largeur }: {
    dimensions: Dimension<T>[];
    lignes: T[];
    filtres: Filtres;
    definir: (cle: string, valeurs: string[]) => void;
    largeur?: number;
}) {
    return (
        <>
            {dimensions.map((d) => {
                const options = [...new Set(lignes.flatMap(d.valeurs))].sort((a, b) => a.localeCompare(b, "fr"));
                if (options.length < 2 && !(filtres[d.cle]?.length)) return null;
                return <FiltreMulti key={d.cle} libelle={d.libelle} options={options} valeurs={filtres[d.cle] ?? []} onChange={(v) => definir(d.cle, v)} largeur={largeur} />;
            })}
        </>
    );
}

/** Rappel des sélections actives (y compris celles faites en cliquant sur les graphiques). */
export function Selections({ filtres, intervalles, libelles, definir, definirIntervalle, effacer }: {
    filtres: Filtres;
    intervalles: Intervalles;
    libelles: Record<string, string>;
    definir: (cle: string, valeurs: string[]) => void;
    definirIntervalle: (cle: string, v: [number, number] | null) => void;
    effacer: () => void;
}) {
    const actifs = Object.entries(filtres).filter(([, v]) => v.length);
    const plages = Object.entries(intervalles);
    if (!actifs.length && !plages.length) return null;
    return (
        <Box sx={{ display: "flex", gap: 0.75, flexWrap: "wrap", alignItems: "center" }}>
            <Typography variant="caption" color="text.secondary">Sélections :</Typography>
            {actifs.map(([cle, valeurs]) => (
                <Chip key={cle} size="small" label={`${libelles[cle] ?? cle} : ${valeurs.length > 2 ? `${valeurs.length} valeurs` : valeurs.join(", ")}`} onDelete={() => definir(cle, [])} />
            ))}
            {plages.map(([cle, [a, b]]) => (
                <Chip key={cle} size="small" label={`${libelles[cle] ?? cle} : ${a.toLocaleString("fr-FR")} – ${b.toLocaleString("fr-FR")}`} onDelete={() => definirIntervalle(cle, null)} />
            ))}
            <Button size="small" startIcon={<FilterAltOffIcon />} onClick={effacer}>Effacer les sélections</Button>
        </Box>
    );
}
