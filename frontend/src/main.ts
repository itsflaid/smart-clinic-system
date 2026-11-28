import { createApp } from 'vue'
import { createPinia } from 'pinia'

import './assets/main.css'
import App from './App.vue'
import router from './router'
import { configureApiClient } from './api/client'
import { useAuthStore } from './stores/auth'

const app = createApp(App)

app.use(createPinia())

const auth = useAuthStore()
configureApiClient({
  getToken: () => auth.token,
  onUnauthorized: () => {
    auth.clearSession()
    void router.push({ name: 'login' })
  },
})

app.use(router)

app.mount('#app')
