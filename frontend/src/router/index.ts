import { createRouter, createWebHistory } from 'vue-router'

import { useAuthStore } from '@/stores/auth'
import { resolveNavigation } from './guard'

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
          component: () => import('@/views/patient/PatientDoctorsView.vue'),
        },
        {
          path: 'doctors/:doctorId',
          name: 'patient-booking',
          component: () => import('@/views/patient/PatientBookingView.vue'),
        },
        {
          path: 'appointments',
          name: 'patient-appointments',
          component: () => import('@/views/patient/PatientAppointmentsView.vue'),
        },
        {
          path: 'profile',
          name: 'patient-profile',
          component: () => import('@/views/patient/PatientProfileView.vue'),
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
          component: () => import('@/views/receptionist/ReceptionistAppointmentsView.vue'),
        },
        {
          path: 'appointments/new',
          name: 'receptionist-new-appointment',
          component: () => import('@/views/receptionist/ReceptionistNewAppointmentView.vue'),
        },
        {
          path: 'appointments/:appointmentId/medical-record',
          name: 'receptionist-medical-record',
          component: () => import('@/views/receptionist/ReceptionistMedicalRecordView.vue'),
        },
        {
          path: 'appointments/:appointmentId/resume',
          name: 'receptionist-resume',
          component: () => import('@/views/receptionist/ReceptionistResumeView.vue'),
        },
        {
          path: 'reports',
          name: 'receptionist-reports',
          component: () => import('@/views/receptionist/ReceptionistReportView.vue'),
        },
        {
          path: 'patients',
          name: 'receptionist-patients',
          component: () => import('@/views/receptionist/ReceptionistPatientsView.vue'),
        },
        {
          path: 'doctors',
          name: 'receptionist-doctors',
          component: () => import('@/views/receptionist/ReceptionistDoctorsView.vue'),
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
