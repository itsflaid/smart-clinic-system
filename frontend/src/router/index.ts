import { createRouter, createWebHistory } from 'vue-router'

import { useAuthStore } from '@/stores/auth'
import { resolveNavigation } from './guard'

const placeholder = () => import('@/views/PlaceholderView.vue')
const patientShell = () => import('@/components/layout/PatientShell.vue')
const receptionistShell = () => import('@/components/layout/ReceptionistShell.vue')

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
      component: patientShell,
      meta: { roles: ['patient'] },
      children: [
        {
          path: '',
          name: 'patient-home',
          component: () => import('@/views/patient/PatientHomeView.vue'),
        },
        {
          path: 'doctors',
          name: 'patient-doctors',
          component: placeholder,
          meta: { title: 'Cari dokter' },
        },
        {
          path: 'appointments',
          name: 'patient-appointments',
          component: placeholder,
          meta: { title: 'Janji saya' },
        },
        {
          path: 'profile',
          name: 'patient-profile',
          component: placeholder,
          meta: { title: 'Profil' },
        },
      ],
    },
    {
      path: '/receptionist',
      component: receptionistShell,
      meta: { roles: ['receptionist'] },
      children: [
        {
          path: '',
          name: 'receptionist-home',
          component: () => import('@/views/receptionist/ReceptionistHomeView.vue'),
        },
        {
          path: 'appointments',
          name: 'receptionist-appointments',
          component: placeholder,
          meta: { title: 'Janji temu' },
        },
        {
          path: 'appointments/new',
          name: 'receptionist-new-appointment',
          component: placeholder,
          meta: { title: 'Buat janji' },
        },
        {
          path: 'patients',
          name: 'receptionist-patients',
          component: placeholder,
          meta: { title: 'Pasien' },
        },
        {
          path: 'doctors',
          name: 'receptionist-doctors',
          component: placeholder,
          meta: { title: 'Dokter' },
        },
      ],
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
