import "react";

// Permite passar variáveis do CSS em `style`.
declare module "react" {
  interface CSSProperties {
    [variavel: `--${string}`]: string | number | undefined;
  }
}
