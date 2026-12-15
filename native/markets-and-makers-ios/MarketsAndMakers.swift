import SwiftUI
import MapKit
import AVKit

@main
struct MarketsAndMakers: App {
    @Environment(\.colorScheme) private var scheme

    var body: some Scene {
        WindowGroup {
            TabView {
                ForEach(Shelf.allCases) { shelf in
                    NavigationStack { BrowseShelf(shelf: shelf) }
                        .tabItem { Label(shelf.title, systemImage: shelf.symbol) }
                }
            }
            .tint(scheme == .dark ? Color(red: 0.58, green: 0.83, blue: 0.69) : Color(red: 0.11, green: 0.29, blue: 0.22))
        }
    }
}

private struct Playback: Identifiable {
    let card: GuestCard
    let url: URL
    let shorts: [GuestCard]
    var id: String { card.id }
}

private struct BrowseShelf: View {
    let shelf: Shelf
    @State private var term = ""
    @State private var format = ""
    @State private var showMap = false
    @State private var cards: [GuestCard] = []
    @State private var next: Int?
    @State private var loading = false
    @State private var failed = false
    @State private var current = UUID()
    @State private var selected: GuestCard?
    @State private var playing: Playback?

    private var key: String { shelf.rawValue + "/" + format + "/" + term }
    private var pins: [GuestCard] { cards.filter { $0.pin != nil } }

    var body: some View {
        ScrollView {
            VStack(spacing: 12) {
                if shelf == .videos {
                    Picker("Video length", selection: $format) {
                        Text("All").tag("")
                        Text("Shorts").tag("short")
                        Text("Full episodes").tag("long")
                    }.pickerStyle(.segmented)
                }
                if shelf == .markets && showMap {
                    if pins.isEmpty {
                        Text("No pins for these dates. See the addresses below.").font(.callout)
                    } else {
                        Map {
                            ForEach(pins) { item in
                                if let pin = item.pin {
                                    Annotation(item.title, coordinate: pin) {
                                        Button { selected = item } label: {
                                            Image(systemName: "storefront.fill").padding(10)
                                                .foregroundStyle(.white).background(.green, in: Circle())
                                        }.accessibilityLabel(item.title + ", " + item.subtitle)
                                    }
                                }
                            }
                        }
                        .id(key + String(pins.count))
                        .frame(height: 260)
                        .clipShape(RoundedRectangle(cornerRadius: 16))
                    }
                }
                LazyVGrid(columns: [GridItem(.adaptive(minimum: 146, maximum: 280), spacing: 12, alignment: .top)], spacing: 18) {
                    ForEach(cards) { item in
                        Button {
                            if let url = item.filmURL {
                                // A shelf refresh must not remove the active Short or change its neighbors.
                                let clips = cards.filter { $0.format == "short" && $0.filmURL != nil }
                                playing = Playback(card: item, url: url, shorts: clips)
                            } else {
                                selected = item
                            }
                        } label: {
                            VStack(alignment: .leading, spacing: 4) {
                                Cover(card: item, shelf: shelf)
                                Text(item.title).font(.headline).lineLimit(2)
                                Text(item.subtitle).font(.subheadline).foregroundStyle(.secondary).lineLimit(2)
                                if let cents = item.priceCents {
                                    Text(Double(cents) / 100, format: .currency(code: "USD")).font(.headline)
                                }
                            }
                            .frame(maxWidth: .infinity, alignment: .topLeading)
                            .contentShape(Rectangle())
                        }.buttonStyle(.plain)
                    }
                }
                if loading {
                    ProgressView().padding()
                } else if failed {
                    ContentUnavailableView {
                        Label("Couldn’t load \(shelf.title)", systemImage: "wifi.exclamationmark")
                    } description: {
                        Text("Check your internet connection and try again.")
                    } actions: {
                        Button("Try again") { Task { await fetch(page: next ?? 1) } }
                    }
                } else if cards.isEmpty && next == nil {
                    ContentUnavailableView(term.isEmpty ? "Nothing to show yet" : "No matches", systemImage: shelf.symbol)
                } else if let next {
                    Button("Show more") { Task { await fetch(page: next) } }.buttonStyle(.bordered)
                }
            }
            .padding(.horizontal, 14)
            .padding(.bottom, 20)
        }
        .navigationTitle(shelf.title)
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            if shelf == .markets {
                Button(showMap ? "Hide map" : "Map") { showMap.toggle() }
            }
        }
        .searchable(text: $term, prompt: "Search \(shelf.title.lowercased())")
        .refreshable { await fetch(page: 1) }
        .task(id: key) {
            if !term.isEmpty {
                do { try await Task.sleep(for: .milliseconds(300)) } catch { return }
            }
            await fetch(page: 1)
        }
        .sheet(item: $selected) { card in Detail(card: card, shelf: shelf) }
        .fullScreenCover(item: $playing) { playback in
            if playback.card.format == "short" {
                ShortTheater(cards: playback.shorts, start: playback.id)
            } else {
                Film(card: playback.card, url: playback.url)
            }
        }
    }

    @MainActor
    private func fetch(page: Int) async {
        let token = UUID()
        current = token
        loading = true
        failed = false
        if page == 1 { next = nil }
        defer { if token == current { loading = false } }
        do {
            let response = try await GuestCatalog.load(shelf, term: term.trimmingCharacters(in: .whitespacesAndNewlines),
                                                       format: format, page: page)
            guard !Task.isCancelled, token == current else { return }
            var seen = Set<String>()
            cards = ((page == 1 ? [] : cards) + response.items).filter { seen.insert($0.id).inserted }
            next = response.next
        } catch {
            guard !Task.isCancelled, token == current else { return }
            failed = true
        }
    }
}

private struct Cover: View {
    let card: GuestCard
    let shelf: Shelf

    var body: some View {
        Color.secondary.opacity(0.1)
            .aspectRatio(shelf == .videos ? 0.8 : 1, contentMode: .fit)
            .overlay {
                AsyncImage(url: card.imageURL) { phase in
                    if let image = phase.image {
                        image.resizable().scaledToFill()
                    } else {
                        Image(systemName: shelf.symbol).font(.largeTitle).foregroundStyle(.secondary)
                    }
                }
            }
            .clipShape(RoundedRectangle(cornerRadius: 14))
            .overlay(alignment: .bottomTrailing) {
                if shelf == .videos {
                    Image(systemName: "play.fill").font(.footnote).padding(10)
                        .foregroundStyle(.white).background(.black.opacity(0.68), in: Circle()).padding(7)
                }
            }
            .accessibilityHidden(true)
    }
}

private struct Detail: View {
    let card: GuestCard
    let shelf: Shelf
    @Environment(\.dismiss) private var dismiss

    var body: some View {
        NavigationStack {
            ScrollView {
                VStack(alignment: .leading, spacing: 12) {
                    Cover(card: card, shelf: shelf).frame(maxWidth: 340).frame(maxWidth: .infinity)
                    Text(card.title).font(.title2.bold())
                    Text(card.subtitle).font(.headline)
                    if let price = card.priceCents {
                        Text(Double(price) / 100, format: .currency(code: "USD")).font(.title3.bold())
                    }
                    if let detail = card.detail, !detail.isEmpty { Text(detail) }
                    if let url = card.webURL {
                        Link("View on Markets & Makers", destination: url).buttonStyle(.borderedProminent)
                        ShareLink(item: url)
                    }
                }.padding().frame(maxWidth: .infinity, alignment: .leading)
            }
            .toolbar { Button("Done") { dismiss() } }
        }
    }
}

private struct PlaybackBar: View {
    let card: GuestCard?
    @Environment(\.dismiss) private var dismiss

    var body: some View {
        HStack {
            Button("Done") { dismiss() }.frame(minHeight: 44)
            Spacer()
            if let link = card?.webURL { ShareLink(item: link) }
        }
        .padding(.horizontal)
        .background(.black)
        .tint(.white)
    }
}

private struct ShortTheater: View {
    let cards: [GuestCard]
    @State private var visible: String?

    init(cards: [GuestCard], start: String) {
        self.cards = cards
        _visible = State(initialValue: start)
    }

    var body: some View {
        ScrollView(.vertical) {
            LazyVStack(spacing: 0) {
                ForEach(cards) { card in
                    ZStack {
                        Color.black
                        if visible == card.id, let url = card.filmURL {
                            Film(card: card, url: url)
                        } else {
                            AsyncImage(url: card.imageURL) { image in image.resizable().scaledToFit() } placeholder: { Color.black }
                        }
                    }
                    .containerRelativeFrame([.vertical, .horizontal])
                    .id(card.id)
                }
            }.scrollTargetLayout()
        }
        .scrollTargetBehavior(.paging)
        .scrollPosition(id: $visible)
        .scrollIndicators(.hidden)
        .safeAreaInset(edge: .top, spacing: 0) {
            PlaybackBar(card: cards.first { $0.id == visible })
        }
        .background(.black)
        .preferredColorScheme(.dark)
    }
}

private struct Film: View {
    let card: GuestCard
    let url: URL
    @Environment(\.scenePhase) private var phase
    @State private var player: AVPlayer?

    var body: some View {
        VStack(spacing: 0) {
            if card.format != "short" { PlaybackBar(card: card) }
            VideoPlayer(player: player)
            HStack {
                VStack(alignment: .leading, spacing: 4) {
                    Text(card.title).lineLimit(2).font(.headline)
                    Text(card.subtitle).font(.subheadline).foregroundStyle(.secondary)
                }
                Spacer()
                if let link = card.webURL {
                    Link(destination: link) { Image(systemName: "bubble.left.and.text.bubble.right").frame(width: 44, height: 44) }
                        .accessibilityLabel("Open video and comments on the website")
                }
            }.padding()
        }
        .background(.black)
        .preferredColorScheme(.dark)
        .tint(.white)
        .onAppear {
            let active = AVPlayer(url: url)
            player = active
            active.play()
        }
        .onChange(of: phase) { _, newPhase in
            if newPhase != .active { player?.pause() }
        }
        .onDisappear {
            player?.pause()
            player?.replaceCurrentItem(with: nil)
            player = nil
        }
    }
}
