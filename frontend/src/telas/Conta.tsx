import type { FormEvent } from "react";
import { Navigate, useSearchParams } from "react-router";

import { destinoSeguro, useConta, useCriarConta, useEntrar } from "../logica/conta";
import { Demonstracao } from "./Demonstracao";
import { Link } from "./Link";

function lerCampos(evento: FormEvent<HTMLFormElement>) {
  evento.preventDefault();
  const campos = new FormData(evento.currentTarget);
  return (nome: string) => String(campos.get(nome) ?? "");
}

export function Entrar() {
  const conta = useConta();
  const entrar = useEntrar();
  const [parametros] = useSearchParams();

  if (conta.data) return <Navigate to={destinoSeguro(parametros.get("voltar"))} replace />;

  return (
    <div className="duas">
      <title>Entrar | CrônicaX</title>
      <h1>Entrar</h1>
      <form
        className="formulario"
        onSubmit={(evento) => {
          const campo = lerCampos(evento);
          entrar.mutate({ email: campo("email"), senha: campo("senha") });
        }}
      >
        <label>
          E-mail
          <input type="email" name="email" autoComplete="email" required />
        </label>
        <label>
          Senha
          <input type="password" name="senha" autoComplete="current-password" required />
        </label>
        {entrar.error && <p role="alert">{entrar.error.message}</p>}
        <button disabled={entrar.isPending}>Entrar</button>
        <p>
          Não tem conta? <Link to={`/criar-conta?${parametros}`}>Criar conta</Link>
        </p>
      </form>
      <Demonstracao destino={destinoSeguro(parametros.get("voltar"))} />
    </div>
  );
}

export function CriarConta() {
  const conta = useConta();
  const criar = useCriarConta();
  const [parametros] = useSearchParams();

  if (conta.data) return <Navigate to={destinoSeguro(parametros.get("voltar"))} replace />;

  return (
    <div className="duas">
      <title>Criar conta | CrônicaX</title>
      <h1>Criar conta</h1>
      <form
        className="formulario"
        onSubmit={(evento) => {
          const campo = lerCampos(evento);
          criar.mutate({ nome: campo("nome"), email: campo("email"), senha: campo("senha") });
        }}
      >
        <label>
          Nome
          <input name="nome" autoComplete="name" minLength={2} maxLength={120} required />
        </label>
        <label>
          E-mail
          <input type="email" name="email" autoComplete="email" required />
        </label>
        <label>
          Senha (mínimo de 8 caracteres)
          <input
            type="password"
            name="senha"
            autoComplete="new-password"
            minLength={8}
            maxLength={128}
            required
          />
        </label>
        {criar.error && <p role="alert">{criar.error.message}</p>}
        <button disabled={criar.isPending}>Criar conta</button>
        <p>
          Já tem conta? <Link to={`/entrar?${parametros}`}>Entrar</Link>
        </p>
      </form>
      <Demonstracao destino={destinoSeguro(parametros.get("voltar"))} />
    </div>
  );
}
