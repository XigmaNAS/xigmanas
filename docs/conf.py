project = 'XigmaNAS'
author = 'XigmaNAS documentation contributors'
version = release = '15.2'

extensions = ['myst_parser', 'sphinx_copybutton', 'sphinxcontrib.lightbox2']
myst_enable_extensions = ['colon_fence', 'deflist']
myst_heading_anchors = 3
# docs/drafts: pages not merged into trunk yet, they are not published
exclude_patterns = ['_build', 'drafts']

html_theme = 'furo'
html_title = 'XigmaNAS documentation'
html_static_path = ['_static']
html_js_files = ['readthedocs.js']
html_css_files = ['custom.css']
# "Edit this page" on every page. To be changed when the documentation has its final repository.
html_theme_options = {
    'light_logo': 'logo.png',
    'dark_logo': 'logo-dark.png',
    'source_repository': 'https://github.com/rucko24/xigmanas-source-mirror/',
    'source_branch': 'docs',
    'source_directory': 'docs/',
}
