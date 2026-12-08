import { useContext, useState } from 'react'
import { Button, Dialog, DialogActions, DialogContent, DialogTitle, Stack, TextField } from '@mui/material'
import { SnackbarContext } from '../context/snackbarContext'
import { envoyerContact } from '../services/contactService'

const initial = { nom: '', prenom: '', email: '', message: '' }

export default function ContactDialog({ open, onClose }: { open: boolean, onClose: () => void }) {
    const snackbar = useContext(SnackbarContext)
    const [form, setForm] = useState(initial)
    const [sending, setSending] = useState(false)

    const change = (field: keyof typeof initial) => (e: React.ChangeEvent<HTMLInputElement>) =>
        setForm(previous => ({ ...previous, [field]: e.target.value }))

    const valide = Object.values(form).every(v => v.trim() !== '')

    const submit = async (e: React.FormEvent) => {
        e.preventDefault()
        setSending(true)
        try {
            await envoyerContact(form)
            snackbar?.trigger({ message: 'Votre message a bien été envoyé.', couleur: 'success' })
            setForm(initial)
            onClose()
        } catch {
            // Les erreurs HTTP sont déjà affichées par l'intercepteur axios
        } finally {
            setSending(false)
        }
    }

    return (
        <Dialog open={open} onClose={onClose} fullWidth maxWidth="sm" component="form" onSubmit={submit}>
            <DialogTitle>Contact</DialogTitle>
            <DialogContent>
                <Stack spacing={2} sx={{ mt: 1 }}>
                    <TextField label="Nom" value={form.nom} onChange={change('nom')} required />
                    <TextField label="Prénom" value={form.prenom} onChange={change('prenom')} required />
                    <TextField label="Email" type="email" value={form.email} onChange={change('email')} required />
                    <TextField label="Message" value={form.message} onChange={change('message')} required multiline minRows={4} />
                </Stack>
            </DialogContent>
            <DialogActions>
                <Button onClick={onClose}>Annuler</Button>
                <Button type="submit" variant="contained" disabled={!valide || sending}>Envoyer</Button>
            </DialogActions>
        </Dialog>
    )
}
