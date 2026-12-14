import { createApp } from 'vue'
import App from './App.vue'
import { session } from './api'
import { i18n } from './i18n'
import { createAppRouter } from './router'
import './style.css'

document.documentElement.lang = i18n.global.locale.value

createApp(App).use(i18n).use(createAppRouter(session)).mount('#app')
