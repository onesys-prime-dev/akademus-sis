import { Composition } from 'remotion';
import { Main } from './Main';

const FPS = 30;
const DURATION_SECONDS = 90;

export const Root: React.FC = () => {
  return (
    <Composition
      id="Main"
      component={Main}
      durationInFrames={DURATION_SECONDS * FPS}
      fps={FPS}
      width={1920}
      height={1080}
    />
  );
};
