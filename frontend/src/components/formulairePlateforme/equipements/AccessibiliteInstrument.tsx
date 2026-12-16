import { FormControl, FormHelperText, Grid, InputLabel, MenuItem, Select, Typography } from "@mui/material";
import { useContext } from "react";
import { Controller, useFormContext } from "react-hook-form";
import { DictionnaireContext } from "../../../context/dictionnaireContext";
import type { Instrument, PlateformeDictionnaire } from "../../../services/plateformeService";

export function AccessibiliteInstrumentCard({ accessibilite, dictionnaireDistant }: {
    accessibilite?: string | null;
    dictionnaireDistant?: PlateformeDictionnaire;
}) {
    const { accessibilitesInstrument, accessibilitesInstrumentStatut } = useContext(DictionnaireContext);
    const optionsDistantes = dictionnaireDistant?.accessibilites_instrument;
    let valeur = "Non renseigné";

    if (accessibilite) {
        if (optionsDistantes) {
            valeur = optionsDistantes[accessibilite] ?? `Accessibilité inconnue (${accessibilite})`;
        } else if (accessibilitesInstrumentStatut === "chargement") {
            valeur = "Chargement...";
        } else if (accessibilitesInstrumentStatut === "erreur") {
            valeur = "Accessibilité indisponible";
        } else {
            valeur = accessibilitesInstrument.find((option) => option.value === accessibilite)?.label
                ?? `Accessibilité inconnue (${accessibilite})`;
        }
    }

    return (
        <Grid size={{ xs: 12, sm: 6 }}>
            <Typography variant="body2" color="text.secondary">Accessibilité</Typography>
            <Typography variant="body1">{valeur}</Typography>
        </Grid>
    );
}

export default function AccessibiliteInstrument() {
    const { control } = useFormContext<Instrument>();
    const { accessibilitesInstrument, accessibilitesInstrumentStatut } = useContext(DictionnaireContext);

    return (
        <Controller
            name="accessibilite"
            control={control}
            render={({ field }) => {
                const valeurInconnue = field.value && !accessibilitesInstrument.some((option) => option.value === field.value);
                return (
                    <FormControl fullWidth sx={{ mb: 2 }} error={accessibilitesInstrumentStatut === "erreur" || (accessibilitesInstrumentStatut === "pret" && !!valeurInconnue)}>
                        <InputLabel id="accessibilite-instrument-label">Accessibilité de l'équipement</InputLabel>
                        <Select
                            {...field}
                            labelId="accessibilite-instrument-label"
                            label="Accessibilité de l'équipement"
                            disabled={accessibilitesInstrumentStatut !== "pret"}
                            value={field.value ?? ""}
                            onChange={(event) => field.onChange(event.target.value || null)}
                        >
                            <MenuItem value="">Non renseigné</MenuItem>
                            {valeurInconnue && <MenuItem value={field.value ?? ""} disabled>{field.value}</MenuItem>}
                            {accessibilitesInstrument.map((accessibilite) => (
                                <MenuItem key={accessibilite.value} value={accessibilite.value}>{accessibilite.label}</MenuItem>
                            ))}
                        </Select>
                        {accessibilitesInstrumentStatut === "chargement" && <FormHelperText>Chargement des options...</FormHelperText>}
                        {accessibilitesInstrumentStatut === "erreur" && <FormHelperText>Impossible de charger les options d'accessibilité. Réessayez en rechargeant la page.</FormHelperText>}
                        {accessibilitesInstrumentStatut === "pret" && valeurInconnue && <FormHelperText>Cette valeur n'est plus disponible. Choisissez une autre option.</FormHelperText>}
                    </FormControl>
                );
            }}
        />
    );
}
