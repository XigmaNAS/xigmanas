PORTNAME=		unison
PORTVERSION=	2.54.0
PORTREVISION=	1
DISTVERSIONPREFIX= v
CATEGORIES=	net
COMMENT=	A user-level file synchronization tool
MAINTAINER=	zoon01@xigmanas.com

PLIST_SUB=	PORTVERSION=${PORTVERSION}
USES=		gmake localbase ocaml:build pkgconfig
NO_PKG_REGISTER=yes
CONFLICTS?=	unison-devel-[0-9]* unison-nox11-[0-9]*

USE_GITHUB=     yes
GH_ACCOUNT=     bcpierce00

MAKE_JOBS_UNSAFE=	yes
# Since 2.53 the build no longer takes UISTYLE; "tui" builds the text-only binary.
MAKE_ENV=	CLIBS="${LIBS:S/^-/-ccopt -/}" \
		COFLAGS="${CFLAGS:C/ *(-[^ ]*) */ -ccopt \"\1 \"/gW}"
ALL_TARGET=	tui

# Install on host system too, otherwise depending ports fail during ./configure process (e.g. scponly).
FORCE_PKG_REGISTER=	yes

do-install:
# XigmaNAS® install
	@echo "Start install to ${XIGMANAS_ROOTFS}"
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/unison ${XIGMANAS_ROOTFS}/usr/local/bin
# XigmaNAS® end install
	@echo "End install to ${XIGMANAS_ROOTFS}"
# Install on host system too, otherwise depending ports fail during ./configure process (e.g. scponly). 
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/unison ${PREFIX}/bin

.include <bsd.port.mk>
