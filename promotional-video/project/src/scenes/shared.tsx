import React from 'react';
import { AbsoluteFill, Img, OffthreadVideo, interpolate, useCurrentFrame, useVideoConfig } from 'remotion';

export const BRAND_BLUE = '#1e40af';
export const BRAND_BG = '#f4f6fb';

export const Caption: React.FC<{ eyebrow?: string; text: string }> = ({ eyebrow, text }) => (
  <AbsoluteFill
    style={{
      justifyContent: 'flex-end',
      alignItems: 'center',
      paddingBottom: 72,
      pointerEvents: 'none',
    }}
  >
    <div
      style={{
        background: 'rgba(15, 23, 42, 0.82)',
        color: 'white',
        padding: '20px 40px',
        borderRadius: 16,
        maxWidth: 1400,
        textAlign: 'center',
        fontFamily: 'Arial, Helvetica, sans-serif',
      }}
    >
      {eyebrow && (
        <div style={{ fontSize: 18, letterSpacing: 2, textTransform: 'uppercase', color: '#93c5fd', marginBottom: 6 }}>
          {eyebrow}
        </div>
      )}
      <div style={{ fontSize: 32, fontWeight: 600, lineHeight: 1.3 }}>{text}</div>
    </div>
  </AbsoluteFill>
);

/**
 * Ken-Burns pan/zoom over a captured screenshot, focused on (focusX, focusY)
 * (0-1 fractions of image width/height) so a region we want kept off-screen
 * (e.g. a real name in a list) can be pushed outside the visible crop.
 */
export const ScreenshotScene: React.FC<{
  src: string;
  focusX: number;
  focusY: number;
  zoomFrom?: number;
  zoomTo?: number;
  eyebrow?: string;
  caption: string;
}> = ({ src, focusX, focusY, zoomFrom = 1.1, zoomTo = 1.25, eyebrow, caption }) => {
  const frame = useCurrentFrame();
  const { durationInFrames } = useVideoConfig();
  const scale = interpolate(frame, [0, durationInFrames], [zoomFrom, zoomTo]);

  return (
    <AbsoluteFill style={{ background: BRAND_BG, overflow: 'hidden' }}>
      <Img
        src={src}
        style={{
          position: 'absolute',
          width: 1920 * scale,
          height: 1080 * scale,
          left: -((1920 * scale - 1920) * focusX),
          top: -((1080 * scale - 1080) * focusY),
        }}
      />
      <Caption eyebrow={eyebrow} text={caption} />
    </AbsoluteFill>
  );
};

export const ClipScene: React.FC<{
  src: string;
  eyebrow?: string;
  caption: string;
  startFrom?: number;
  /** Crop scale/focus, for pushing an unwanted region (e.g. a dialog) out of frame. */
  scale?: number;
  focusX?: number;
  focusY?: number;
}> = ({ src, eyebrow, caption, startFrom = 0, scale = 1, focusX = 0.5, focusY = 0.5 }) => {
  return (
    <AbsoluteFill style={{ background: BRAND_BG, overflow: 'hidden' }}>
      <OffthreadVideo
        src={src}
        startFrom={startFrom}
        style={{
          position: 'absolute',
          width: 1920 * scale,
          height: 1080 * scale,
          left: -((1920 * scale - 1920) * focusX),
          top: -((1080 * scale - 1080) * focusY),
          objectFit: 'cover',
        }}
      />
      <Caption eyebrow={eyebrow} text={caption} />
    </AbsoluteFill>
  );
};

export const CardScene: React.FC<{ title: string; subtitle: string }> = ({ title, subtitle }) => {
  const frame = useCurrentFrame();
  const { durationInFrames } = useVideoConfig();
  const opacity = interpolate(frame, [0, 15, durationInFrames - 15, durationInFrames], [0, 1, 1, 0], {
    extrapolateLeft: 'clamp',
    extrapolateRight: 'clamp',
  });
  const translateY = interpolate(frame, [0, 20], [20, 0], { extrapolateRight: 'clamp' });

  return (
    <AbsoluteFill
      style={{
        background: `linear-gradient(135deg, #0f172a 0%, ${BRAND_BLUE} 100%)`,
        justifyContent: 'center',
        alignItems: 'center',
        fontFamily: 'Arial, Helvetica, sans-serif',
        color: 'white',
        opacity,
        transform: `translateY(${translateY}px)`,
      }}
    >
      <div style={{ fontSize: 88, fontWeight: 800, letterSpacing: 1 }}>{title}</div>
      <div style={{ fontSize: 34, marginTop: 24, color: '#bfdbfe', maxWidth: 1400, textAlign: 'center' }}>
        {subtitle}
      </div>
    </AbsoluteFill>
  );
};
