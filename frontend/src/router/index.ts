import { createRouter, createWebHistory } from 'vue-router'

import { useAuthStore } from '@/stores/auth'
import { resolveNavigation } from './guard'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    // 'home' hanya pintu masuk: guard mengalihkan ke beranda sesuai role / login.
    { path: '/', name: 'home', component: () => import('@/views/NotFoundView.vue') },
    {
      path: '/login',
      name: 'login',
      component: () => import('@/views/LoginView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/register',
      name: 'register',
      component: () => import('@/views/RegisterView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/patient',
      name: 'patient-home',
      component: () => import('@/views/patient/PatientHomeView.vue'),
      meta: { roles: ['patient'] },
    },
    {
      path: '/receptionist',
      name: 'receptionist-home',
      component: () => import('@/views/receptionist/ReceptionistHomeView.vue'),
      meta: { roles: ['receptionist'] },
    },
    { path: '/styleguide', name: 'styleguide', component: () => import('@/views/StyleguideView.vue') },
    { path: '/forbidden', name: 'forbidden', component: () => import('@/views/ForbiddenView.vue') },
    {
      path: '/:pathMatch(.*)*',
      name: 'not-found',
      component: () => import('@/views/NotFoundView.vue'),
    },
  ],
})

router.beforeEach((to) => resolveNavigation(to, useAuthStore()))

export default router
