import React from 'react';
import { AbsoluteFill, Sequence, staticFile } from 'remotion';
import { MotionScene, MontageScene } from './scenes/shared';

const FPS = 30;
const f = (seconds: number) => Math.round(seconds * FPS);

export const Main: React.FC = () => <AbsoluteFill style={{background:'#09172f'}}>
  <Sequence from={f(0)} durationInFrames={f(6)}><MotionScene kind="title" eyebrow="" caption="" /></Sequence>
  <Sequence from={f(6)} durationInFrames={f(8)}><MotionScene kind="problem" eyebrow="" caption="" /></Sequence>
  <Sequence from={f(14)} durationInFrames={f(8)}><MotionScene kind="admin" eyebrow="Administrator" caption="Role based access, shaped around each staff member’s responsibilities." /></Sequence>
  <Sequence from={f(22)} durationInFrames={f(10)}><MotionScene kind="registrar" eyebrow="Registrar" caption="Enrollment records, document requests, and clearance in one workflow." /></Sequence>
  <Sequence from={f(32)} durationInFrames={f(10)}><MotionScene kind="student" eyebrow="Student" caption="Choose subjects online and track clearance requirements as they progress." /></Sequence>
  <Sequence from={f(42)} durationInFrames={f(10)}><MotionScene kind="faculty" eyebrow="Faculty" caption="Review class lists and submit grades directly into the system." /></Sequence>
  <Sequence from={f(52)} durationInFrames={f(10)}><MotionScene kind="chair" eyebrow="Chairperson" caption="Coordinate teaching loads and plan section schedules in a weekly view." /></Sequence>
  <Sequence from={f(62)} durationInFrames={f(6)}><MotionScene kind="dean" eyebrow="Dean" caption="Review grade approvals with clear status for every class." /></Sequence>
  <Sequence from={f(68)} durationInFrames={f(6)}><MotionScene kind="finance" eyebrow="Finance" caption="Track assessments, payments, and balances in the student ledger." /></Sequence>
  <Sequence from={f(74)} durationInFrames={f(4)}><MotionScene kind="notifications" eyebrow="Connected campus" caption="Keep stakeholders informed and carry your institution’s identity across the platform." /></Sequence>
  <Sequence from={f(78)} durationInFrames={f(1)}><MontageScene src="screenshots/admin_overview_promo.png" label="Institution overview" index={0} /></Sequence>
  <Sequence from={f(79)} durationInFrames={f(1)}><MontageScene src="screenshots/dean_grade_approvals.png" label="Grade approvals" index={1} /></Sequence>
  <Sequence from={f(80)} durationInFrames={f(1)}><MontageScene src="screenshots/finance_ledger_promo.png" label="Finance ledger" index={2} /></Sequence>
  <Sequence from={f(81)} durationInFrames={f(1)}><MontageScene src="screenshots/branding.png" label="Branding settings" index={3} /></Sequence>
  <Sequence from={f(82)} durationInFrames={f(8)}><MotionScene kind="closing" eyebrow="" caption="" closing /></Sequence>
</AbsoluteFill>;
