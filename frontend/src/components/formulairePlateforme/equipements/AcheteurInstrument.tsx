import { Autocomplete, TextField } from "@mui/material";
import { useContext } from "react";
import { Controller, useFormContext } from "react-hook-form";
import { DictionnaireContext } from "../../../context/dictionnaireContext";
import type { Instrument } from "../../../services/plateformeService";

export default function AcheteurInstrument() {
    const { control } = useFormContext<Instrument>();
    const { employeur } = useContext(DictionnaireContext);

    return (
        <Controller
            name="acheteur_id"
            control={control}
            render={({ field }) => (
                <Autocomplete
                    options={employeur}
                    value={employeur.find((option) => option.id === field.value) ?? null}
                    onChange={(_, option) => field.onChange(option?.id ?? null)}
                    onBlur={field.onBlur}
                    getOptionLabel={(option) => option.acronyme ? `${option.nom} (${option.acronyme})` : option.nom}
                    isOptionEqualToValue={(option, value) => option.id === value.id}
                    renderInput={(params) => <TextField {...params} label="Acheteur (facultatif)" inputRef={field.ref} />}
                    sx={{ mb: 2 }}
                />
            )}
        />
    );
}
