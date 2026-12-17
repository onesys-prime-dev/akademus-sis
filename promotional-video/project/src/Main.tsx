import React from 'react';
import { AbsoluteFill, Sequence, staticFile } from 'remotion';
import { ScreenshotScene, ClipScene, CardScene } from './scenes/shared';

const FPS = 30;
const f = (seconds: number) => Math.round(seconds * FPS);

export const Main: React.FC = () => {
  return (
    <AbsoluteFill style={{ backgroundColor: '#000' }}>
      <Sequence from={f(0)} durationInFrames={f(6)}>
        <CardScene title="AKADEMUS SIS" subtitle="One platform, built to run the entire academic life of your institution." />
      </Sequence>

      <Sequence from={f(6)} durationInFrames={f(8)}>
        <CardScene
          title="Scattered systems. One school."
          subtitle="Enrollment forms. Spreadsheets. Approvals chasing signatures across offices."
        />
      </Sequence>

      {/* admin_access: the real top-row admin account sits near the very top
          of the table (see PROGRESS.md ruling) — focus low/center so the Ken
          Burns pan stays on the generic demo rows below it. */}
      <Sequence from={f(14)} durationInFrames={f(8)}>
        <ScreenshotScene
          src={staticFile('screenshots/admin_access.png')}
          focusX={0.5}
          focusY={1.0}
          zoomFrom={1.6}
          zoomTo={1.7}
          eyebrow="Admin Console"
          caption="Precise, role-based access control for every staff member."
        />
      </Sequence>

      {/* registrar_enrollment: cropped to the top KPI-card row; at 2.95x
          (top-anchored) the "Recent Enrollment Changes" list, which names a
          test student, starts just below the frame edge (see PROGRESS.md). */}
      <Sequence from={f(22)} durationInFrames={f(10)}>
        <ClipScene
          src={staticFile('clips/registrar_enrollment.webm')}
          startFrom={210}
          scale={2.95}
          focusX={0.5}
          focusY={0.0}
          eyebrow="Registrar"
          caption="Every student's enrollment, managed from a single dashboard."
        />
      </Sequence>

      <Sequence from={f(32)} durationInFrames={f(10)}>
        <ClipScene
          src={staticFile('clips/student_enlistment.webm')}
          startFrom={210}
          eyebrow="Student Portal"
          caption="Students enlist, track clearance, and see where they stand."
        />
      </Sequence>

      {/* faculty_grades: cropped to the bottom-left class-card area, away
          from the centered "No Department Assigned" dialog (see
          PROGRESS.md ruling). */}
      <Sequence from={f(42)} durationInFrames={f(10)}>
        <ClipScene
          src={staticFile('clips/faculty_grades.webm')}
          startFrom={210}
          scale={3.4}
          focusX={0.04}
          focusY={0.92}
          eyebrow="Faculty"
          caption="Faculty see their classes and submit grades directly."
        />
      </Sequence>

      <Sequence from={f(52)} durationInFrames={f(10)}>
        <ClipScene
          src={staticFile('clips/chairperson_scheduling.webm')}
          startFrom={210}
          eyebrow="Chairperson"
          caption="Chairpersons assign teaching loads and build section schedules."
        />
      </Sequence>

      <Sequence from={f(62)} durationInFrames={f(6)}>
        <ScreenshotScene
          src={staticFile('screenshots/dean_grade_approvals.png')}
          focusX={0.3}
          focusY={0.35}
          eyebrow="Dean"
          caption="Deans review grade approvals with full visibility."
        />
      </Sequence>

      {/* finance_ledger: focus left half (Cashier search + stat cards),
          away from the "Recent Payments" panel on the right (see
          PROGRESS.md ruling on the named test student it shows). */}
      <Sequence from={f(68)} durationInFrames={f(6)}>
        <ScreenshotScene
          src={staticFile('screenshots/finance_ledger.png')}
          focusX={0.0}
          focusY={0.2}
          zoomFrom={1.8}
          zoomTo={1.9}
          eyebrow="Finance"
          caption="Tuition, fees, and payments in one running ledger."
        />
      </Sequence>

      <Sequence from={f(74)} durationInFrames={f(4)}>
        {/* admin_overview: cropped to the action banner and stat cards, above
            the "Recent Institutional Changes" list, which names real-looking
            student accounts. */}
        <ScreenshotScene
          src={staticFile('screenshots/admin_overview.png')}
          focusX={0.378}
          focusY={0.0}
          zoomFrom={2.1}
          zoomTo={2.2}
          eyebrow="Admin Console"
          caption="Institution-wide metrics and pending actions at a glance."
        />
      </Sequence>

      <Sequence from={f(78)} durationInFrames={f(4)}>
        <ScreenshotScene
          src={staticFile('screenshots/branding.png')}
          focusX={0.5}
          focusY={0.3}
          eyebrow="Branding"
          caption="Carries your institution's own name and branding."
        />
      </Sequence>

      <Sequence from={f(82)} durationInFrames={f(8)}>
        <CardScene title="AKADEMUS SIS" subtitle="Everything your school runs on, in one place. See it for your institution today." />
      </Sequence>
    </AbsoluteFill>
  );
};
