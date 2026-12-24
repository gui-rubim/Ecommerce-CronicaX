from estoque.texto import gerar_slug


def test_gerar_slug() -> None:
    assert gerar_slug('  Áudio & Reunião: 27" ') == "audio-reuniao-27"
