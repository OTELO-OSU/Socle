import { useState } from "react";
import { TextField, type TextFieldProps } from "@mui/material";
import {
    Controller,
    type Control,
    type ControllerFieldState,
    type ControllerRenderProps,
    type FieldValues,
    type Path,
    type RegisterOptions,
    useFormContext,
} from "react-hook-form";

type NombreTextFieldProps<TFieldValues extends FieldValues = FieldValues> = {
    name: Path<TFieldValues>;
    control?: Control<TFieldValues>;
    label?: string;
    labelTF?: string;
    rules?: RegisterOptions<TFieldValues, Path<TFieldValues>>;
} & Omit<TextFieldProps, "name" | "label">;

/**
 * Champ texte de saisie d'un nombre décimal. Les hooks sont dans un composant dédié :
 * ils ne peuvent pas être appelés directement dans la fonction `render` du Controller.
 */
function ChampNombre<TFieldValues extends FieldValues>({ field, fieldState, label, restProps }: {
    field: ControllerRenderProps<TFieldValues, Path<TFieldValues>>;
    fieldState: ControllerFieldState;
    label: string;
    restProps: Omit<TextFieldProps, "name" | "label">;
}) {
    const valeurFormulaire = field.value?.toString() ?? "";
    const [displayValue, setDisplayValue] = useState(valeurFormulaire);
    const [valeurPrecedente, setValeurPrecedente] = useState(valeurFormulaire);

    // Resynchronise l'affichage quand la valeur du formulaire change de l'extérieur (reset, chargement...)
    if (valeurFormulaire !== valeurPrecedente) {
        setValeurPrecedente(valeurFormulaire);
        setDisplayValue(valeurFormulaire);
    }

    return (
        <TextField
            size="small"
            fullWidth
            label={label}
            type="text"
            inputMode="decimal"
            value={displayValue}
            error={!!fieldState.error}
            onBlur={field.onBlur}
            inputRef={field.ref}
            name={field.name}
            onChange={(e) => {
                let v = e.target.value;

                // Chiffres + un seul point
                v = v.replace(/[^0-9.]/g, "");
                v = v.replace(/(\..*)\./g, "$1");

                setDisplayValue(v);

                if (v === "") {
                    field.onChange(null);
                    return;
                }

                // On ne met à jour RHF que si c'est un nombre "terminé"
                if (!v.endsWith(".")) {
                    const n = Number(v);
                    if (!Number.isNaN(n)) {
                        field.onChange(n);
                    }
                }
            }}
            {...restProps}
            helperText={fieldState.error?.message ?? restProps.helperText}
        />
    );
}

export default function NombreTextField<TFieldValues extends FieldValues = FieldValues>({
    name,
    control,
    label,
    labelTF,
    rules,
    ...restProps
}: NombreTextFieldProps<TFieldValues>) {
    const { control: contextControl } = useFormContext<TFieldValues>();

    return (
        <Controller
            name={name}
            control={control ?? contextControl}
            rules={rules}
            render={({ field, fieldState }) => (
                <ChampNombre field={field} fieldState={fieldState} label={label ?? labelTF ?? "Nombre"} restProps={restProps} />
            )}
        />
    );
}
