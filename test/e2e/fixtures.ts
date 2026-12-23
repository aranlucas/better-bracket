import { test as base } from "@e2e-dev/web";
import type config from "../../e2e.config.ts";

type NoFixtures = Record<never, never>;

// Types the services declared in e2e.config.ts.
export const test = base.extend<NoFixtures, NoFixtures, typeof config>({});
