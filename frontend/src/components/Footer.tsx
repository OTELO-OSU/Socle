import { useState } from 'react'
import { Box, Button } from '@mui/material'
import ContactDialog from './ContactDialog'

export default function Footer() {
    const [open, setOpen] = useState(false)

    return (
        <Box component="footer" sx={{ display: 'flex', justifyContent: 'center', alignItems: 'center', flexShrink: 0, gap: 3, py: 1, borderTop: 1, borderColor: 'divider' }}>
            <Button size="small" onClick={() => setOpen(true)}>Contact</Button>
            <ContactDialog open={open} onClose={() => setOpen(false)} />
        </Box>
    )
}
