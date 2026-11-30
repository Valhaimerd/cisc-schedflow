<script setup lang="ts">
import { nextTick, shallowRef, useTemplateRef } from "vue";
import WorkspaceNavIcon from "./WorkspaceNavIcon.vue";
import { dialogBackdrop } from "./dialog-backdrop";
import { scheduleRequest } from "./schedule-workspace-api";

const props = defineProps<{ live?: boolean; registrar?: boolean; csrf: string; loading?: boolean }>();
const emit = defineEmits<{ session: [registrar: boolean, csrf: string] }>();
const dialog = useTemplateRef<HTMLDialogElement>("dialog");
const passwordInput = useTemplateRef<HTMLInputElement>("passwordInput");
const email = shallowRef("");
const password = shallowRef("");
const passwordVisible = shallowRef(false);
const error = shallowRef("");
const busy = shallowRef(false);
const backdrop = dialogBackdrop(() => dialog.value?.close(), () => busy.value);

function openLogin() {
  if (props.loading || busy.value) return;
  dialog.value?.showModal();
}

function resetLogin() {
  email.value = "";
  password.value = "";
  passwordVisible.value = false;
  error.value = "";
}

async function changeSession() {
  if (busy.value) return;
  busy.value = true;
  error.value = "";
  try {
    const session = await scheduleRequest<{ registrar: boolean; csrfToken: string }>("session", {
      method: props.registrar ? "DELETE" : "POST", csrf: props.csrf,
      body: props.registrar ? undefined : { email: email.value.trim(), password: password.value },
    });
    emit("session", session.registrar, session.csrfToken);
    dialog.value?.close();
  } catch (reason) {
    error.value = reason instanceof Error ? reason.message : "Unable to change the session.";
  } finally {
    password.value = "";
    passwordVisible.value = false;
    busy.value = false;
  }
  if (error.value) {
    await nextTick();
    passwordInput.value?.focus();
  }
}
</script>

<template>
  <div class="workspace-info">
    <div class="mode-buttons account-card" role="group" aria-label="Account">
      <button type="button" aria-haspopup="dialog" :disabled="loading || busy" :data-loading="loading || busy || undefined" @click="openLogin">
        <WorkspaceNavIcon name="account" />
        {{ registrar ? "Registrar" : "Log in" }}
      </button>
    </div>
    <a class="overlay-toggle about-schedflow" href="/welcome">
      <WorkspaceNavIcon name="info" />
      About SchedFlow
    </a>

    <dialog ref="dialog" class="workspace-info-dialog" aria-labelledby="workspace-info-title" aria-describedby="workspace-info-copy"
      v-on="backdrop" @cancel="busy && $event.preventDefault()" @close="resetLogin" @keydown.esc.stop>
      <div class="account-dialog-layout">
        <div class="account-dialog-brand">
          <div class="account-brand-lockup">
            <img src="/schedflow-gradient-wordmark.png" alt="SchedFlow" width="2172" height="724" />
          </div>
          <figure class="account-brand-plan">
            <div class="account-plan-art" aria-hidden="true">
              <img src="/floor-plans/ground-floor.png" alt="" width="1536" height="1024" />
              <span class="account-plan-highlight"></span>
            </div>
            <figcaption>CISC ground floor</figcaption>
          </figure>
        </div>
        <button type="button" class="account-dialog-close" aria-label="Close" :disabled="busy" @click="dialog?.close()">
          <WorkspaceNavIcon name="close" />
        </button>
        <div class="account-dialog-body">
          <h2 id="workspace-info-title">
            <span v-if="!registrar" class="login-symbol">
              <img src="/schedflow-gradient-icon.png" alt="" width="1254" height="1254" />
            </span>
            {{ registrar ? "Registrar account" : "Log in" }}
          </h2>
          <p id="workspace-info-copy">{{ registrar ? "Log out to return to guest access." : live
            ? "Use your SchedFlow account email."
            : "Sign-in is unavailable in this preview. You can browse the map and schedules as a guest." }}</p>
          <form v-if="live" class="account-dialog-form" @submit.prevent="changeSession">
            <template v-if="!registrar">
              <div class="account-field">
                <label for="workspace-login-email">Email</label>
                <input id="workspace-login-email" v-model="email" name="email" type="email" autocomplete="username"
                  autocapitalize="none" maxlength="254" :readonly="busy" required autofocus />
              </div>
              <div class="account-field">
                <label for="workspace-login-password">Password</label>
                <div class="account-password">
                  <input id="workspace-login-password" ref="passwordInput" v-model="password" name="password" :type="passwordVisible ? 'text' : 'password'"
                    autocomplete="current-password" maxlength="1024" :readonly="busy" required />
                  <button type="button" class="account-password-toggle" aria-controls="workspace-login-password" :disabled="busy"
                    :aria-label="passwordVisible ? 'Hide password' : 'Show password'" @click="passwordVisible = !passwordVisible">
                    <WorkspaceNavIcon name="view" />
                    {{ passwordVisible ? "Hide" : "Show" }}
                  </button>
                </div>
              </div>
            </template>
            <p v-if="error" class="account-dialog-error" role="alert">{{ error }}</p>
            <button type="submit" class="account-dialog-primary" :disabled="busy" :autofocus="registrar">
              {{ registrar ? (busy ? "Logging out…" : "Log out") : (busy ? "Logging in…" : "Log in") }}
            </button>
          </form>
          <form v-else class="account-dialog-form" method="dialog">
            <button type="submit" class="account-dialog-primary" autofocus>Continue as guest</button>
          </form>
        </div>
      </div>
    </dialog>
  </div>
</template>

<style scoped>
.account-card button {
  padding-inline: 10px;
  white-space: nowrap;
}

.account-card button:hover {
  background: #eef3e9;
}

.login-symbol {
  display: flex;
  flex: none;
  align-items: center;
  justify-content: center;
  width: 2.25em;
  height: 30px;
}

.login-symbol img {
  flex: none;
  width: 3.2em;
  height: auto;
}

.about-schedflow {
  text-decoration: none;
  white-space: nowrap;
}

.workspace-info-dialog {
  width: min(744px, calc(100% - 32px));
  max-height: calc(100dvh - 24px);
  padding: 0;
  border: 1px solid #eff6ee80;
  border-radius: 22px;
  background: #fcfdf9;
  color: var(--ink);
  font: inherit;
  box-shadow: 0 32px 90px #061b1580;
  overscroll-behavior: contain;
  pointer-events: auto;
}

.workspace-info-dialog::backdrop {
  background: #0a231bd1;
  backdrop-filter: blur(6px);
}

.account-dialog-layout {
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);
}

.account-dialog-brand {
  --map-accent: #f3c64e;
  display: grid;
  align-content: space-between;
  gap: 28px;
  padding: 26px 24px;
  overflow: hidden;
  background: radial-gradient(#abcdb64d 1px, transparent 1px) 0 0 / 16px 16px, #103f2e;
  color: #e7f2e6;
}

.account-brand-lockup {
  justify-self: start;
  padding: 8px 14px;
  border-radius: 9px;
  background: #eff6ee;
}

.account-brand-lockup img {
  display: block;
  width: clamp(146px, 26vw, 186px);
  max-width: 100%;
  height: 48px;
  object-fit: cover;
}

.account-brand-plan {
  min-width: 0;
  margin: 0;
}

.account-plan-art {
  position: relative;
  margin-inline: -6px;
}

.account-plan-art img {
  display: block;
  width: 100%;
  height: auto;
  filter: grayscale(1) contrast(1.25);
  mix-blend-mode: luminosity;
  opacity: .67;
}

.account-plan-highlight {
  position: absolute;
  inset: 7% auto auto 21%;
  width: 19%;
  height: 26%;
  box-sizing: border-box;
  border: 1px solid var(--map-accent);
  background: #f3c64e40;
}

.account-brand-plan figcaption {
  display: flex;
  align-items: center;
  gap: 8px;
  padding-top: 12px;
  border-top: 1px solid #abcdb65c;
  font-size: 12px;
  font-weight: 700;
}

.account-brand-plan figcaption::before {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--map-accent);
  content: "";
}

.account-dialog-close {
  position: absolute;
  inset: 14px 14px auto auto;
  z-index: 1;
  display: grid;
  width: 44px;
  height: 44px;
  place-items: center;
  padding: 0;
  border: 1px solid #cddbd0;
  border-radius: 50%;
  background: #fff;
  color: var(--ink);
  cursor: pointer;
}

.account-dialog-close:hover:enabled { background: #e7f0e7; }

.account-dialog-body {
  min-width: 0;
  padding: 43px clamp(24px, 5vw, 44px) 36px;
}

.workspace-info-dialog h2 {
  display: flex;
  align-items: center;
  gap: 5px;
  margin: 0 26px 0 0;
  font-size: clamp(28px, 4.2vw, 40px);
  font-weight: 800;
  line-height: 1.08;
  letter-spacing: -.045em;
}

.account-dialog-body > p {
  margin: 9px 0 27px;
  color: #4e6358;
}

.account-dialog-form {
  display: grid;
  gap: 16px;
}

.account-field {
  display: grid;
  min-width: 0;
  gap: 7px;
  font-size: 13px;
  font-weight: 700;
}

.account-field input,
.account-password {
  width: 100%;
  min-width: 0;
  border: 1px solid #adbfb3;
  border-radius: 9px;
  background: #fff;
  color: var(--ink);
}

.account-field input {
  min-height: 50px;
  padding: 8px 13px;
  font: 500 16px/1.5 Manrope, system-ui, sans-serif;
}

.account-password {
  display: flex;
  align-items: center;
}

.account-password input {
  flex: 1;
  min-height: 48px;
  border: 0;
  background: transparent;
}

.account-password-toggle {
  display: inline-flex;
  flex: 0 0 74px;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 44px;
  margin-inline-end: 3px;
  padding: 0 6px;
  border: 0;
  border-radius: 6px;
  background: transparent;
  color: var(--ink);
  font: inherit;
  font-size: 12px;
  cursor: pointer;
}

.account-password-toggle:hover:enabled { background: #eef3e9; }
.account-field > input:focus-visible,
.account-password:has(input:focus-visible) { outline: 2px solid var(--ink); outline-offset: 2px; }
.account-password input:focus-visible { outline: none; }

.account-dialog-primary {
  min-height: 50px;
  margin-top: 3px;
  padding: 9px 16px;
  border: 0;
  border-radius: 9px;
  background: var(--ink);
  color: #fff;
  font: inherit;
  font-weight: 800;
  cursor: pointer;
}

.account-dialog-primary:hover:enabled { background: #1b573e; }
.workspace-info-dialog button:disabled { opacity: .65; cursor: default; }

.account-dialog-error {
  margin: 0;
  padding: 9px 11px;
  border-radius: 7px;
  background: #fff2ef;
  color: #802d22;
  overflow-wrap: anywhere;
}

@media (max-width: 610px) {
  .workspace-info-dialog {
    width: min(420px, calc(100% - 24px));
  }

  .account-dialog-layout {
    grid-template-columns: minmax(0, 1fr);
  }

  .account-dialog-brand {
    position: relative;
    isolation: isolate;
    padding: 17px 20px;
  }

  .account-brand-lockup {
    padding: 4px 8px;
  }

  .account-brand-lockup img {
    width: 146px;
    height: 40px;
  }

  .account-brand-plan {
    position: absolute;
    inset: -28px 52px auto auto;
    z-index: -1;
    width: 152px;
    opacity: .65;
  }

  .account-brand-plan figcaption {
    display: none;
  }

  .account-dialog-close {
    inset: 12px 12px auto auto;
    background: #eff6ee;
  }

  .account-dialog-close:focus-visible {
    outline-color: #fff;
  }

  .account-dialog-body {
    padding: 24px 22px;
  }

  .account-dialog-body > p {
    margin-bottom: 22px;
  }
}

@media (max-width: 380px) {
  .account-card {
    padding-inline: 2px;
  }

  .account-card button {
    gap: 4px;
    padding-inline: 3px;
  }

  .about-schedflow {
    gap: 4px;
    padding-inline: 6px;
  }
}
</style>
