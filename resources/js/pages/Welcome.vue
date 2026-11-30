<script setup lang="ts">
import { Head } from "@inertiajs/vue3";
import { useTemplateRef } from "vue";
import WelcomeStory from "../welcome/WelcomeStory.vue";
import { useWelcomeMotion } from "../welcome/useWelcomeMotion";

defineOptions({ name: "WelcomePage" });

const welcome = useTemplateRef<HTMLElement>("welcome");
const { scrollToPosition } = useWelcomeMotion(welcome);
</script>

<template>
  <Head title="Welcome to CISC Schedflow · CMU" />
  <div id="top" ref="welcome" class="welcome-page">
    <a class="skip" href="#main">Skip to content</a>
    <header>
      <div class="wrap nav">
        <a class="brand" href="#top" aria-label="CISC Schedflow home"
          ><span class="brand-icon" aria-hidden="true"
            ><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
              <rect x="3" y="5" width="18" height="16" rx="3" />
              <path d="M7 2v6M17 2v6M3 11h18M7 15h3M14 15h3M7 18h3" /></svg
          ></span>
          <div>
            <div class="brand-name">
              <span class="brand-prefix">CISC </span>Schedflow<span class="brand-dot">.</span>
            </div>
            <div class="brand-sub">
              <span class="brand-sub-full">CISC · Central Mindanao University</span
              ><span class="brand-sub-short">CISC · CMU</span>
            </div>
          </div></a
        >
        <nav class="nav-links" aria-label="Main navigation">
          <a href="#overview">The map</a><a href="#workflow">How it works</a
          ><a href="#welcome">Welcome <span aria-hidden="true">↗</span></a>
        </nav>
        <a class="button button-yellow nav-cta" data-cta-place="nav" href="/explore" aria-label="Explore CISC Schedflow"
          ><span>Explore<span class="nav-cta-detail"> CISC Schedflow</span></span
          ><span class="arrow" aria-hidden="true">↗</span></a
        >
      </div>
      <div class="scroll-progress" aria-hidden="true" id="scroll-progress"></div>
    </header>
    <main id="main">
      <div class="wrap hero">
        <section class="hero-copy">
          <div class="eyebrow">Welcome to CISC Schedflow</div>
          <h1>
            <span class="hero-line"><span>Find your way</span></span
            ><span class="hero-line"><span>around</span></span
            ><span class="hero-line"
              ><span><em>CISC.</em></span></span
            >
          </h1>
          <p class="hero-description">
            Explore both floors of the CISC building and find its classrooms, laboratories, and shared rooms.
          </p>
          <div class="hero-actions">
            <a data-cta-place="hero" class="button button-yellow button-primary" href="/explore"
              >Explore CISC Schedflow <span class="arrow" aria-hidden="true">↗</span></a
            ><a class="quiet-link" href="#overview">Take a look around <span aria-hidden="true">↓</span></a>
          </div>
          <div class="hero-bottom">
            <div class="cmu-monogram" aria-hidden="true">CMU</div>
            <div class="university">
              Central Mindanao University<br /><span>College of Information Sciences and Computing</span>
            </div>
          </div>
        </section>
        <div class="hero-art" aria-label="Preview of the CISC building map">
          <div class="orb" aria-hidden="true"></div>
          <div class="art-kicker"><span>Central Mindanao University</span><span>Building map</span></div>
          <div class="preview-tilt">
            <div class="workspace">
              <div class="window-bar">
                <div class="window-dots" aria-hidden="true"><i></i><i></i><i></i></div>
                <strong>CISC Schedflow</strong><span>Ground floor</span>
              </div>
              <div class="workspace-body">
                <div class="workspace-heading">
                  <div>
                    <h2>CISC building</h2>
                    <p>Ground floor</p>
                  </div>
                  <span class="sample-label">Illustrative plan</span>
                </div>
                <img
                  class="floor-preview"
                  src="/floor-plans/ground-floor.png"
                  width="1536"
                  height="1024"
                  alt="Ground floor plan showing the building layout and central corridor"
                />
              </div>
            </div>
          </div>
          <div class="floating-note">
            <span class="check" aria-hidden="true">↗</span>
            <div><strong>Two floors to explore</strong><small>Select a room on the map.</small></div>
          </div>
          <div class="art-caption">
            <span class="preview-caption">CISC building · Central Mindanao University</span
            ><span aria-hidden="true">↗</span>
          </div>
        </div>
      </div>
      <div class="context-strip">
        <div class="wrap context-inner">
          <div class="context-label">CISC SCHEDFLOW.<br />BUILDING EXPLORER.</div>
          <div class="context-item">Ground floor</div>
          <div class="context-item">Second floor</div>
          <div class="context-item">Interactive rooms</div>
        </div>
      </div>
      <section class="wrap intro" id="overview">
        <div class="section-heading reveal">
          <h2>Explore the<br />CISC building.</h2>
          <p>Use an interactive floor plan to locate the room you’re looking for.</p>
        </div>
        <div class="features">
          <article class="feature reveal">
            <span class="feature-icon" aria-hidden="true">⌘</span>
            <h3>Switch floors</h3>
            <p>Choose the ground or second floor to see how each level is laid out.</p>
          </article>
          <article class="feature reveal">
            <span class="feature-icon" aria-hidden="true">◎</span>
            <h3>Select a room</h3>
            <p>Click, tap, or use the keyboard to highlight a classroom, laboratory, or shared room.</p>
          </article>
          <article class="feature reveal">
            <span class="feature-icon" aria-hidden="true">＋</span>
            <h3>Zoom and pan</h3>
            <p>Look closer, move around the plan, or use Fit building to reset the view.</p>
          </article>
        </div>
      </section>
      <section class="kinetic" aria-labelledby="kinetic-title">
        <h2 class="sr-only" id="kinetic-title">The CISC floor plans and rooms.</h2>
        <div class="kinetic-pin">
          <div class="kinetic-meta">
            <span>CISC Schedflow / Building explorer</span><span>Central Mindanao University</span>
          </div>
          <div class="kinetic-orbit" aria-hidden="true"></div>
          <div class="kinetic-type" aria-hidden="true">
            <span class="kinetic-word kinetic-row-one">TWO.</span
            ><span class="kinetic-word kinetic-row-two">FLOORS.</span
            ><span class="kinetic-word kinetic-row-three">ONE MAP.</span>
          </div>
          <span class="scene-label label-room" aria-hidden="true">GROUND FLOOR</span
          ><span class="scene-label label-class" aria-hidden="true">SECOND FLOOR</span
          ><span class="scene-label label-time" aria-hidden="true">CISC BUILDING</span>
          <div class="kinetic-bottom">
            <p>Classrooms, laboratories,<br />and shared rooms.</p>
            <div class="kinetic-meter" aria-hidden="true"><span></span></div>
            <span>Central Mindanao University</span>
          </div>
        </div>
      </section>
      <WelcomeStory :scroll-to-position="scrollToPosition" />
      <section class="welcome wrap" id="welcome">
        <h2 class="reveal">Explore the<br /><em>CISC map.</em></h2>
        <div>
          <a data-cta-place="bottom" class="button button-yellow button-primary" href="/explore"
            >Explore CISC Schedflow <span class="arrow" aria-hidden="true">↗</span></a
          >
        </div>
      </section>
    </main>
    <footer>
      <div class="wrap footer-inner">
        <div class="footer-brand">
          CISC Schedflow<span style="color: #86967b">.</span>
          <span style="font-size: 10px; font-weight: 400; margin-left: 8px">CISC · CMU</span>
        </div>
        <p>Central Mindanao University · College of Information Sciences and Computing</p>
        <a href="#top">Back to top <span aria-hidden="true">↑</span></a>
      </div>
    </footer>
  </div>
</template>

<style src="../../css/welcome.css"></style>
