PORTNAME=		mbuffer
DISTVERSION=	20261024
CATEGORIES=		misc
MASTER_SITES=	https://www.maier-komor.de/software/mbuffer/

MAINTAINER=		zoon01@xigmanas.com
COMMENT=		Tool for buffering data streams
WWW=			https://www.maier-komor.de/mbuffer.html

# XigmaNAS® contains license files
NO_LICENSES_INSTALL=	yes
NO_LICENSES_DIALOGS=	yes
LICENSE=		GPLv3+

USES=			autoreconf gmake localbase ssl tar:tgz
GNU_CONFIGURE=	yes
FORTIFY_UNSAFE=	yes

post-patch:
	@${REINPLACE_CMD} -e 's@bash@sh@' \
		${WRKSRC}/Makefile.in \
		${WRKSRC}/mkversion.sh

do-install:
# XigmaNAS® install
	@echo "Start install to ${XIGMANAS_ROOTFS}"
	@${INSTALL_PROGRAM} -v ${WRKSRC}/${PORTNAME} ${XIGMANAS_ROOTFS}${PREFIX}/bin
# XigmaNAS® end install
	@echo "End install to ${XIGMANAS_ROOTFS}"

.include <bsd.port.mk>
