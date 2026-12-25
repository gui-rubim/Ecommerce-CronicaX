import { QueryClientProvider } from "@tanstack/react-query";
import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import { createBrowserRouter, createRoutesFromElements, Route } from "react-router";
import { RouterProvider } from "react-router/dom";

import { consultas } from "./logica/consultas";
import { fecharAbertura } from "./telas/abertura";
import { Carrinho } from "./telas/Carrinho";
import { Catalogo } from "./telas/Catalogo";
import { Checkout } from "./telas/Checkout";
import { CriarConta, Entrar } from "./telas/Conta";
import { Estrutura } from "./telas/Estrutura";
import { ExigeLogin } from "./telas/ExigeLogin";
import { Inicio } from "./telas/Inicio";
import { NaoEncontrada } from "./telas/NaoEncontrada";
import { DetalheDoPedido, MeusPedidos } from "./telas/Pedidos";
import { Produto } from "./telas/Produto";
import { EstruturaDoPainel } from "./telas/painel/EstruturaDoPainel";
import { PedidosDoPainel } from "./telas/painel/Pedidos";
import { ProdutoNoPainel } from "./telas/painel/Produto";
import { NovoProduto, ProdutosDoPainel } from "./telas/painel/Produtos";
import { Resumo } from "./telas/painel/Resumo";
import "@fontsource-variable/anybody/standard.css";
import "@fontsource-variable/familjen-grotesk/index.css";
import "./telas/estilo.css";

const rotas = createBrowserRouter(
  createRoutesFromElements(
    <Route element={<Estrutura />}>
      <Route path="/" element={<Inicio />} />
      <Route path="/produtos" element={<Catalogo />} />
      <Route path="/produtos/:slug" element={<Produto />} />
      <Route path="/carrinho" element={<Carrinho />} />
      <Route path="/entrar" element={<Entrar />} />
      <Route path="/criar-conta" element={<CriarConta />} />
      <Route element={<ExigeLogin />}>
        <Route path="/checkout" element={<Checkout />} />
        <Route path="/pedidos" element={<MeusPedidos />} />
        <Route path="/pedidos/:id" element={<DetalheDoPedido />} />
        <Route path="/painel" element={<EstruturaDoPainel />}>
          <Route index element={<Resumo />} />
          <Route path="produtos" element={<ProdutosDoPainel />} />
          <Route path="produtos/novo" element={<NovoProduto />} />
          <Route path="produtos/:id" element={<ProdutoNoPainel />} />
          <Route path="pedidos" element={<PedidosDoPainel />} />
        </Route>
      </Route>
      <Route path="*" element={<NaoEncontrada />} />
    </Route>,
  ),
);

createRoot(document.getElementById("raiz")!).render(
  <StrictMode>
    <QueryClientProvider client={consultas}>
      <RouterProvider router={rotas} />
    </QueryClientProvider>
  </StrictMode>,
);
void fecharAbertura();
