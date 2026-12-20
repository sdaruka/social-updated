import 'vuetify/styles'
import { createVuetify } from 'vuetify'
import * as components from 'vuetify/components'
import * as directives from 'vuetify/directives'
import { aliases, mdi } from 'vuetify/iconsets/mdi'
import '@mdi/font/css/materialdesignicons.css'

const midnightMagentaTheme = {
    dark: true,
    colors: {
        background: '#110012',
        surface: '#1a001c',
        primary: '#e0006c',
        'primary-darken-1': '#c2005d',
        secondary: '#4f4b50',
        'secondary-darken-1': '#3a373a',
        error: '#B00020',
        info: '#2196F3',
        success: '#4CAF50',
        warning: '#FB8C00',
    },
}

export default createVuetify({
    components,
    directives,
    theme: {
        defaultTheme: 'midnightMagentaTheme',
        themes: {
            midnightMagentaTheme,
        },
    },
    icons: {
        defaultSet: 'mdi',
        aliases,
        sets: {
            mdi,
        },
    },
})
