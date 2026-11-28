import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'

import App from '../App.vue'

describe('App', () => {
  it('merender RouterView sebagai kerangka utama', () => {
    const wrapper = mount(App, { global: { stubs: { RouterView: true } } })
    expect(wrapper.html()).toContain('router-view')
  })
})
