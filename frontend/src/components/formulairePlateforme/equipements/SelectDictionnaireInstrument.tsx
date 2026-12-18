import { FormControl, FormHelperText, InputLabel, MenuItem, Select } from "@mui/material";
import { Controller, useFormContext } from "react-hook-form";
import type { StatutDictionnaire } from "../../../provider/DictionnaireProvider";
import type { OptionInstrument } from "../../../services/dictionnaireService";
import type { Instrument } from "../../../services/plateformeService";

export default function SelectDictionnaireInstrument({ name, label, options, statut, messageErreur }: {
    name: "accessibilite" | "operateur";
    label: string;
    options: OptionInstrument[];
    statut: StatutDictionnaire;
    messageErreur: string;
}) {
    const { control } = useFormContext<Instrument>();
    const labelId = `${name}-instrument-label`;

    return (
        <Controller
            name={name}
            control={control}
            render={({ field }) => {
                const valeurInconnue = field.value && !options.some((option) => option.value === field.value);
                return (
                    <FormControl fullWidth sx={{ mb: 2 }} error={statut === "erreur" || (statut === "pret" && !!valeurInconnue)}>
                        <InputLabel id={labelId}>{label}</InputLabel>
                        <Select
                            {...field}
                            labelId={labelId}
                            label={label}
                            disabled={statut !== "pret"}
                            value={field.value ?? ""}
                            onChange={(event) => field.onChange(event.target.value || null)}
                        >
                            <MenuItem value="">Non renseigné</MenuItem>
                            {valeurInconnue && <MenuItem value={field.value ?? ""} disabled>{field.value}</MenuItem>}
                            {options.map((option) => (
                                <MenuItem key={option.value} value={option.value}>{option.label}</MenuItem>
                            ))}
                        </Select>
                        {statut === "chargement" && <FormHelperText>Chargement des options...</FormHelperText>}
                        {statut === "erreur" && <FormHelperText>{messageErreur} Réessayez en rechargeant la page.</FormHelperText>}
                        {statut === "pret" && valeurInconnue && <FormHelperText>Cette valeur n'est plus disponible. Choisissez une autre option.</FormHelperText>}
                    </FormControl>
                );
            }}
        />
    );
}
